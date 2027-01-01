import { LIBRARY_NICHE_COLORS } from "../../tokens/palettes/libraryScenes";
import { useEffect, useId, useState } from "react";

type RoomThemeKey = "ember" | "obsidian" | "alabaster" | "midnight" | "botanical" | "crimson";

type NookPalette = {
  wallTop: string;
  wallBot: string;
  recessTop: string;
  recessBot: string;
  trimHi: string;
  trimMid: string;
  trimLo: string;
  board: string;
  boardHi: string;
  glowCore: string;
  glowMid: string;
  glowOuter: string;
  shadeHi: string;
  shadeTop: string;
  shadeBot: string;
  shadeRim: string;
  brassLight: string;
  brassMid: string;
  brassDark: string;
  /** Book cloth colours: [oxblood, forest, walnut, ochre, slate, plum, leather] */
  books: [string, string, string, string, string, string, string];
  ribbon: string;
  dim: string;
  dimOn: number;
  dimOff: number;
};

const NOOK_PALETTES: Record<RoomThemeKey, NookPalette> = {
  ember: {
    wallTop: LIBRARY_NICHE_COLORS.c41, wallBot: LIBRARY_NICHE_COLORS.c42, recessTop: LIBRARY_NICHE_COLORS.c43, recessBot: LIBRARY_NICHE_COLORS.c44,
    trimHi: LIBRARY_NICHE_COLORS.c45, trimMid: LIBRARY_NICHE_COLORS.c46, trimLo: LIBRARY_NICHE_COLORS.c47, board: LIBRARY_NICHE_COLORS.c16, boardHi: LIBRARY_NICHE_COLORS.c48,
    glowCore: LIBRARY_NICHE_COLORS.c49, glowMid: LIBRARY_NICHE_COLORS.c50, glowOuter: LIBRARY_NICHE_COLORS.c51,
    shadeHi: LIBRARY_NICHE_COLORS.c52, shadeTop: LIBRARY_NICHE_COLORS.c53, shadeBot: LIBRARY_NICHE_COLORS.c54, shadeRim: LIBRARY_NICHE_COLORS.c55,
    brassLight: LIBRARY_NICHE_COLORS.c56, brassMid: LIBRARY_NICHE_COLORS.c57, brassDark: LIBRARY_NICHE_COLORS.c58,
    books: [LIBRARY_NICHE_COLORS.c59, LIBRARY_NICHE_COLORS.c60, LIBRARY_NICHE_COLORS.c61, LIBRARY_NICHE_COLORS.c62, LIBRARY_NICHE_COLORS.c63, LIBRARY_NICHE_COLORS.c64, LIBRARY_NICHE_COLORS.c65],
    ribbon: LIBRARY_NICHE_COLORS.c66, dim: LIBRARY_NICHE_COLORS.c67, dimOn: 0.42, dimOff: 0.72,
  },
  botanical: {
    wallTop: LIBRARY_NICHE_COLORS.c68, wallBot: LIBRARY_NICHE_COLORS.c69, recessTop: LIBRARY_NICHE_COLORS.c70, recessBot: LIBRARY_NICHE_COLORS.c71,
    trimHi: LIBRARY_NICHE_COLORS.c72, trimMid: LIBRARY_NICHE_COLORS.c73, trimLo: LIBRARY_NICHE_COLORS.c74, board: LIBRARY_NICHE_COLORS.c75, boardHi: LIBRARY_NICHE_COLORS.c76,
    glowCore: LIBRARY_NICHE_COLORS.c77, glowMid: LIBRARY_NICHE_COLORS.c78, glowOuter: LIBRARY_NICHE_COLORS.c79,
    shadeHi: LIBRARY_NICHE_COLORS.c80, shadeTop: LIBRARY_NICHE_COLORS.c81, shadeBot: LIBRARY_NICHE_COLORS.c82, shadeRim: LIBRARY_NICHE_COLORS.c83,
    brassLight: LIBRARY_NICHE_COLORS.c84, brassMid: LIBRARY_NICHE_COLORS.c85, brassDark: LIBRARY_NICHE_COLORS.c86,
    books: [LIBRARY_NICHE_COLORS.c87, LIBRARY_NICHE_COLORS.c88, LIBRARY_NICHE_COLORS.c89, LIBRARY_NICHE_COLORS.c90, LIBRARY_NICHE_COLORS.c91, LIBRARY_NICHE_COLORS.c92, LIBRARY_NICHE_COLORS.c93],
    ribbon: LIBRARY_NICHE_COLORS.c51, dim: LIBRARY_NICHE_COLORS.c94, dimOn: 0.4, dimOff: 0.7,
  },
  midnight: {
    wallTop: LIBRARY_NICHE_COLORS.c95, wallBot: LIBRARY_NICHE_COLORS.c96, recessTop: LIBRARY_NICHE_COLORS.c97, recessBot: LIBRARY_NICHE_COLORS.c98,
    trimHi: LIBRARY_NICHE_COLORS.c99, trimMid: LIBRARY_NICHE_COLORS.c100, trimLo: LIBRARY_NICHE_COLORS.c101, board: LIBRARY_NICHE_COLORS.c102, boardHi: LIBRARY_NICHE_COLORS.c103,
    glowCore: LIBRARY_NICHE_COLORS.c104, glowMid: LIBRARY_NICHE_COLORS.c105, glowOuter: LIBRARY_NICHE_COLORS.c106,
    shadeHi: LIBRARY_NICHE_COLORS.c107, shadeTop: LIBRARY_NICHE_COLORS.c108, shadeBot: LIBRARY_NICHE_COLORS.c109, shadeRim: LIBRARY_NICHE_COLORS.c110,
    brassLight: LIBRARY_NICHE_COLORS.c111, brassMid: LIBRARY_NICHE_COLORS.c112, brassDark: LIBRARY_NICHE_COLORS.c113,
    books: [LIBRARY_NICHE_COLORS.c114, LIBRARY_NICHE_COLORS.c115, LIBRARY_NICHE_COLORS.c116, LIBRARY_NICHE_COLORS.c117, LIBRARY_NICHE_COLORS.c118, LIBRARY_NICHE_COLORS.c119, LIBRARY_NICHE_COLORS.c120],
    ribbon: LIBRARY_NICHE_COLORS.c121, dim: LIBRARY_NICHE_COLORS.c122, dimOn: 0.42, dimOff: 0.72,
  },
  obsidian: {
    wallTop: LIBRARY_NICHE_COLORS.c123, wallBot: LIBRARY_NICHE_COLORS.c124, recessTop: LIBRARY_NICHE_COLORS.c125, recessBot: LIBRARY_NICHE_COLORS.c126,
    trimHi: LIBRARY_NICHE_COLORS.c127, trimMid: LIBRARY_NICHE_COLORS.c128, trimLo: LIBRARY_NICHE_COLORS.c129, board: LIBRARY_NICHE_COLORS.c130, boardHi: LIBRARY_NICHE_COLORS.c131,
    glowCore: LIBRARY_NICHE_COLORS.c132, glowMid: LIBRARY_NICHE_COLORS.c133, glowOuter: LIBRARY_NICHE_COLORS.c134,
    shadeHi: LIBRARY_NICHE_COLORS.c92, shadeTop: LIBRARY_NICHE_COLORS.c135, shadeBot: LIBRARY_NICHE_COLORS.c136, shadeRim: LIBRARY_NICHE_COLORS.c137,
    brassLight: LIBRARY_NICHE_COLORS.c138, brassMid: LIBRARY_NICHE_COLORS.c139, brassDark: LIBRARY_NICHE_COLORS.c140,
    books: [LIBRARY_NICHE_COLORS.c141, LIBRARY_NICHE_COLORS.c142, LIBRARY_NICHE_COLORS.c143, LIBRARY_NICHE_COLORS.c144, LIBRARY_NICHE_COLORS.c145, LIBRARY_NICHE_COLORS.c146, LIBRARY_NICHE_COLORS.c147],
    ribbon: LIBRARY_NICHE_COLORS.c148, dim: LIBRARY_NICHE_COLORS.c149, dimOn: 0.42, dimOff: 0.74,
  },
  alabaster: {
    wallTop: LIBRARY_NICHE_COLORS.c37, wallBot: LIBRARY_NICHE_COLORS.c150, recessTop: LIBRARY_NICHE_COLORS.c151, recessBot: LIBRARY_NICHE_COLORS.c152,
    trimHi: LIBRARY_NICHE_COLORS.c37, trimMid: LIBRARY_NICHE_COLORS.c153, trimLo: LIBRARY_NICHE_COLORS.c154, board: LIBRARY_NICHE_COLORS.c155, boardHi: LIBRARY_NICHE_COLORS.c37,
    glowCore: LIBRARY_NICHE_COLORS.c37, glowMid: LIBRARY_NICHE_COLORS.c156, glowOuter: LIBRARY_NICHE_COLORS.c157,
    shadeHi: LIBRARY_NICHE_COLORS.c158, shadeTop: LIBRARY_NICHE_COLORS.c159, shadeBot: LIBRARY_NICHE_COLORS.c160, shadeRim: LIBRARY_NICHE_COLORS.c161,
    brassLight: LIBRARY_NICHE_COLORS.c162, brassMid: LIBRARY_NICHE_COLORS.c163, brassDark: LIBRARY_NICHE_COLORS.c164,
    books: [LIBRARY_NICHE_COLORS.c165, LIBRARY_NICHE_COLORS.c166, LIBRARY_NICHE_COLORS.c167, LIBRARY_NICHE_COLORS.c168, LIBRARY_NICHE_COLORS.c169, LIBRARY_NICHE_COLORS.c170, LIBRARY_NICHE_COLORS.c171],
    ribbon: LIBRARY_NICHE_COLORS.c51, dim: LIBRARY_NICHE_COLORS.c172, dimOn: 0.06, dimOff: 0.18,
  },
  crimson: {
    wallTop: LIBRARY_NICHE_COLORS.cr01, wallBot: LIBRARY_NICHE_COLORS.cr02, recessTop: LIBRARY_NICHE_COLORS.cr03, recessBot: LIBRARY_NICHE_COLORS.cr04,
    trimHi: LIBRARY_NICHE_COLORS.cr05, trimMid: LIBRARY_NICHE_COLORS.cr06, trimLo: LIBRARY_NICHE_COLORS.cr07, board: LIBRARY_NICHE_COLORS.cr08, boardHi: LIBRARY_NICHE_COLORS.cr09,
    glowCore: LIBRARY_NICHE_COLORS.cr10, glowMid: LIBRARY_NICHE_COLORS.cr11, glowOuter: LIBRARY_NICHE_COLORS.cr12,
    shadeHi: LIBRARY_NICHE_COLORS.cr13, shadeTop: LIBRARY_NICHE_COLORS.cr14, shadeBot: LIBRARY_NICHE_COLORS.cr15, shadeRim: LIBRARY_NICHE_COLORS.cr16,
    brassLight: LIBRARY_NICHE_COLORS.cr17, brassMid: LIBRARY_NICHE_COLORS.cr18, brassDark: LIBRARY_NICHE_COLORS.cr19,
    books: [LIBRARY_NICHE_COLORS.cr20, LIBRARY_NICHE_COLORS.cr21, LIBRARY_NICHE_COLORS.cr22, LIBRARY_NICHE_COLORS.cr23, LIBRARY_NICHE_COLORS.cr24, LIBRARY_NICHE_COLORS.cr25, LIBRARY_NICHE_COLORS.cr26],
    ribbon: LIBRARY_NICHE_COLORS.cr12, dim: LIBRARY_NICHE_COLORS.cr27, dimOn: 0.4, dimOff: 0.72,
  },
};

const LIGHT_NOOK: Partial<NookPalette> = {
  wallTop: LIBRARY_NICHE_COLORS.c173,
  wallBot: LIBRARY_NICHE_COLORS.c174,
  recessTop: LIBRARY_NICHE_COLORS.c175,
  recessBot: LIBRARY_NICHE_COLORS.c176,
  trimHi: LIBRARY_NICHE_COLORS.c177,
  trimMid: LIBRARY_NICHE_COLORS.c178,
  trimLo: LIBRARY_NICHE_COLORS.c179,
  board: LIBRARY_NICHE_COLORS.c180,
  boardHi: LIBRARY_NICHE_COLORS.c181,
  glowCore: LIBRARY_NICHE_COLORS.c182,
  glowMid: LIBRARY_NICHE_COLORS.c183,
  glowOuter: LIBRARY_NICHE_COLORS.c184,
  dim: LIBRARY_NICHE_COLORS.c185,
  dimOn: 0.12,
  dimOff: 0.3,
};

function readTheme(): { room: RoomThemeKey; isLight: boolean } {
  if (typeof document === "undefined") return { room: "ember", isLight: false };
  const h = document.documentElement;
  const raw = (h.getAttribute("data-hw-theme") || "ember").toLowerCase();
  const room: RoomThemeKey =
    raw === "obsidian" || raw === "alabaster" || raw === "midnight" || raw === "botanical" || raw === "crimson" ? raw : "ember";
  const scheme = (h.getAttribute("data-theme") || h.getAttribute("data-hw-palette") || "dark").toLowerCase();
  return { room, isLight: room === "alabaster" ? false : scheme === "light" };
}

type SpineSpec = [x: number, w: number, h: number, colour: number, gilt?: boolean];

const SPINES_TOP: SpineSpec[] = [
  [40, 11, 50, 0, true], [52, 9, 56, 1], [62, 13, 47, 2, true], [76, 8, 53, 3],
  [85, 12, 58, 4, true], [98, 10, 49, 5], [109, 14, 54, 6, true],
];
const SPINES_BOT: SpineSpec[] = [
  [176, 12, 52, 1, true], [189, 9, 46, 0], [199, 14, 56, 6, true], [214, 10, 50, 3],
  [225, 12, 54, 5, true], [238, 9, 48, 4], [248, 13, 55, 2, true], [262, 10, 51, 0],
];

function Spine({ x, w, h, base, colour, gilt, gild, shadeId }: {
  x: number; w: number; h: number; base: number; colour: string; gilt?: boolean; gild: string; shadeId: string;
}) {
  const y = base - h;
  return (
    <g>
      <rect x={x} y={y} width={w} height={h} rx="1.2" fill={colour} />
      <rect x={x} y={y} width={w} height={h} rx="1.2" fill={`url(#${shadeId})`} />
      {gilt ? (
        <g stroke={gild} strokeOpacity="0.7" strokeWidth="0.8">
          <line x1={x + 1.5} y1={y + 6} x2={x + w - 1.5} y2={y + 6} />
          <line x1={x + 1.5} y1={y + 8.5} x2={x + w - 1.5} y2={y + 8.5} />
          <line x1={x + 1.5} y1={base - 7} x2={x + w - 1.5} y2={base - 7} />
        </g>
      ) : (
        <rect x={x + 2} y={y + h * 0.32} width={w - 4} height={h * 0.22} rx="0.6" fill={LIBRARY_NICHE_COLORS.c01} fillOpacity="0.16" />
      )}
    </g>
  );
}

/**
 * Library reading nook: carved arched niche with a built-in back bookcase,
 * banker's lamp (click toggles the light), open folio on a book stack,
 * spectacles, inkwell + quill, teacup, desk globe and carriage clock.
 * Flush on the Continue Reading plank (viewBox 0 0 320 260, plank at y=260).
 * Reacts to all 4 room themes + Light/Dark. No idle animation.
 */
export function LibraryStudyNiche() {
  const uid = useId().replace(/:/g, "");
  const id = (name: string) => `hw-nook-${uid}-${name}`;
  const [theme, setTheme] = useState(readTheme);
  const [lampOn, setLampOn] = useState(true);
  const on = lampOn;

  useEffect(() => {
    const obs = new MutationObserver(() => setTheme(readTheme()));
    obs.observe(document.documentElement, {
      attributes: true,
      attributeFilter: ["data-hw-theme", "data-theme", "data-hw-palette", "data-hw-scheme"],
    });
    return () => obs.disconnect();
  }, []);

  const P: NookPalette = theme.isLight
    ? { ...NOOK_PALETTES[theme.room], ...LIGHT_NOOK }
    : NOOK_PALETTES[theme.room];
  const B = P.books;

  return (
    <button
      type="button"
      className={`hw-lib-niche${on ? " is-lit" : ""}`}
      data-niche-theme={theme.room}
      aria-pressed={on}
      aria-label={on ? "Turn off reading lamp" : "Turn on reading lamp"}
      onClick={() => setLampOn((v) => !v)}
    >
      <svg className="hw-lib-niche__svg" viewBox="0 0 320 260" width="320" height="260" preserveAspectRatio="xMidYMax meet" aria-hidden="true">
        <defs>
          <linearGradient id={id("recess")} x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stopColor={P.recessTop} />
            <stop offset="100%" stopColor={P.recessBot} />
          </linearGradient>
          <linearGradient id={id("trim")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={P.trimLo} />
            <stop offset="18%" stopColor={P.trimHi} />
            <stop offset="50%" stopColor={P.trimMid} />
            <stop offset="82%" stopColor={P.trimHi} />
            <stop offset="100%" stopColor={P.trimLo} />
          </linearGradient>
          <linearGradient id={id("sideShadeL")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={LIBRARY_NICHE_COLORS.c02} stopOpacity="0.62" />
            <stop offset="100%" stopColor={LIBRARY_NICHE_COLORS.c02} stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("sideShadeR")} x1="1" y1="0" x2="0" y2="0">
            <stop offset="0%" stopColor={LIBRARY_NICHE_COLORS.c02} stopOpacity="0.55" />
            <stop offset="100%" stopColor={LIBRARY_NICHE_COLORS.c02} stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("topShade")} x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stopColor={LIBRARY_NICHE_COLORS.c02} stopOpacity={theme.isLight ? 0.3 : 0.7} />
            <stop offset="100%" stopColor={LIBRARY_NICHE_COLORS.c02} stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("spineShade")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={LIBRARY_NICHE_COLORS.c02} stopOpacity="0.35" />
            <stop offset="35%" stopColor={LIBRARY_NICHE_COLORS.c03} stopOpacity="0.1" />
            <stop offset="100%" stopColor={LIBRARY_NICHE_COLORS.c02} stopOpacity="0.4" />
          </linearGradient>
          <linearGradient id={id("board")} x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stopColor={P.boardHi} />
            <stop offset="100%" stopColor={P.board} />
          </linearGradient>
          <radialGradient id={id("halo")} cx="68%" cy="50%" r="58%">
            <stop offset="0%" stopColor={P.glowCore} stopOpacity={on ? 0.34 : 0.02} />
            <stop offset="40%" stopColor={P.glowMid} stopOpacity={on ? 0.18 : 0.01} />
            <stop offset="75%" stopColor={P.glowOuter} stopOpacity={on ? 0.07 : 0} />
            <stop offset="100%" stopColor={P.glowOuter} stopOpacity="0" />
          </radialGradient>
          <linearGradient id={id("cone")} x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stopColor={P.glowCore} stopOpacity={on ? 0.55 : 0} />
            <stop offset="60%" stopColor={P.glowMid} stopOpacity={on ? 0.16 : 0} />
            <stop offset="100%" stopColor={P.glowMid} stopOpacity="0" />
          </linearGradient>
          <radialGradient id={id("pool")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor={P.glowCore} stopOpacity={on ? 0.5 : 0} />
            <stop offset="100%" stopColor={P.glowMid} stopOpacity="0" />
          </radialGradient>
          <radialGradient id={id("shade")} cx="50%" cy="20%" r="80%">
            <stop offset="0%" stopColor={P.shadeHi} />
            <stop offset="45%" stopColor={P.shadeTop} />
            <stop offset="100%" stopColor={P.shadeBot} />
          </radialGradient>
          <linearGradient id={id("brass")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={P.brassDark} />
            <stop offset="28%" stopColor={P.brassLight} />
            <stop offset="60%" stopColor={P.brassMid} />
            <stop offset="100%" stopColor={P.brassDark} />
          </linearGradient>
          <linearGradient id={id("brassV")} x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stopColor={P.brassLight} />
            <stop offset="50%" stopColor={P.brassMid} />
            <stop offset="100%" stopColor={P.brassDark} />
          </linearGradient>
          <linearGradient id={id("inkGlass")} x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stopColor={LIBRARY_NICHE_COLORS.c04} />
            <stop offset="42%" stopColor={LIBRARY_NICHE_COLORS.c05} />
            <stop offset="100%" stopColor={LIBRARY_NICHE_COLORS.c06} />
          </linearGradient>
          <linearGradient id={id("pageL")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={LIBRARY_NICHE_COLORS.c07} />
            <stop offset="68%" stopColor={on ? LIBRARY_NICHE_COLORS.c186 : LIBRARY_NICHE_COLORS.c187} />
            <stop offset="100%" stopColor={LIBRARY_NICHE_COLORS.c08} />
          </linearGradient>
          <linearGradient id={id("pageR")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={LIBRARY_NICHE_COLORS.c09} />
            <stop offset="30%" stopColor={on ? LIBRARY_NICHE_COLORS.c188 : LIBRARY_NICHE_COLORS.c189} />
            <stop offset="100%" stopColor={LIBRARY_NICHE_COLORS.c10} />
          </linearGradient>
          <linearGradient id={id("cup")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={LIBRARY_NICHE_COLORS.c11} />
            <stop offset="34%" stopColor={LIBRARY_NICHE_COLORS.c12} />
            <stop offset="68%" stopColor={LIBRARY_NICHE_COLORS.c13} />
            <stop offset="100%" stopColor={LIBRARY_NICHE_COLORS.c14} />
          </linearGradient>
          <radialGradient id={id("softShadow")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor={LIBRARY_NICHE_COLORS.c19} stopOpacity="0.82" />
            <stop offset="62%" stopColor={LIBRARY_NICHE_COLORS.c19} stopOpacity="0.32" />
            <stop offset="100%" stopColor={LIBRARY_NICHE_COLORS.c19} stopOpacity="0" />
          </radialGradient>
          <radialGradient id={id("bulbGlow")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor={P.glowCore} stopOpacity="0.82" />
            <stop offset="55%" stopColor={P.glowCore} stopOpacity="0.28" />
            <stop offset="100%" stopColor={P.glowCore} stopOpacity="0" />
          </radialGradient>
          <clipPath id={id("recessClip")}>
            <path d="M 30 260 L 30 104 C 30 52 88 26 160 26 C 232 26 290 52 290 104 L 290 260 Z" />
          </clipPath>
        </defs>

        {/* Carved moulding arch + keystone */}
        <path d="M 6 260 L 6 102 C 6 38 72 4 160 4 C 248 4 314 38 314 102 L 314 260 Z" fill={`url(#${id("trim")})`} />
        <path d="M 6 260 L 6 102 C 6 38 72 4 160 4 C 248 4 314 38 314 102 L 314 260" fill="none" stroke={P.trimHi} strokeOpacity="0.55" strokeWidth="1" />
        <path d="M 18 260 L 18 103 C 18 46 80 15 160 15 C 240 15 302 46 302 103 L 302 260 Z" fill={P.trimLo} />
        <path d="M 22 260 L 22 104 C 22 49 84 20 160 20 C 236 20 298 49 298 104 L 298 260" fill="none" stroke={P.trimHi} strokeOpacity="0.4" strokeWidth="0.9" />
        <path d="M 151 2 L 169 2 L 166 22 L 154 22 Z" fill={`url(#${id("trim")})`} stroke={P.trimHi} strokeOpacity="0.6" strokeWidth="0.8" />
        <line x1="160" y1="6" x2="160" y2="18" stroke={P.brassMid} strokeOpacity="0.55" strokeWidth="0.8" />

        {/* Recessed back wall with built-in bookcase */}
        <g clipPath={`url(#${id("recessClip")})`}>
          <rect x="30" y="20" width="260" height="240" fill={`url(#${id("recess")})`} />
          <g stroke={P.trimMid} strokeOpacity="0.28" strokeWidth="0.8">
            <line x1="95" y1="26" x2="95" y2="260" />
            <line x1="160" y1="26" x2="160" y2="260" />
            <line x1="225" y1="26" x2="225" y2="260" />
          </g>

          {SPINES_TOP.map(([x, w, h, c, g]) => (
            <Spine key={`t${x}`} x={x} w={w} h={h} base={118} colour={B[c]} gilt={g} gild={P.brassMid} shadeId={id("spineShade")} />
          ))}
          <g transform="rotate(14 128 118)">
            <rect x="124" y="66" width="11" height="52" rx="1.2" fill={B[1]} />
            <rect x="124" y="66" width="11" height="52" rx="1.2" fill={`url(#${id("spineShade")})`} />
          </g>
          <rect x="150" y="108" width="40" height="10" rx="1" fill={B[5]} />
          <rect x="153" y="99" width="34" height="9" rx="1" fill={B[6]} />
          <line x1="153" y1="103.5" x2="187" y2="103.5" stroke={P.brassMid} strokeOpacity="0.5" strokeWidth="0.7" />
          {/* Carriage clock + desk globe */}
          <rect x="214" y="98" width="20" height="20" rx="3" fill={`url(#${id("brass")})`} opacity="0.85" />
          <circle cx="224" cy="107" r="6" fill={LIBRARY_NICHE_COLORS.c15} opacity="0.85" />
          <path d="M 224 103 L 224 107 L 227 108.5" stroke={LIBRARY_NICHE_COLORS.c16} strokeWidth="0.9" strokeLinecap="round" fill="none" />
          <path d="M 248 118 L 270 118 L 266 114 L 252 114 Z" fill={`url(#${id("brass")})`} opacity="0.85" />
          <line x1="259" y1="114" x2="259" y2="109" stroke={P.brassMid} strokeWidth="1.4" />
          <circle cx="259" cy="100" r="9" fill={B[4]} opacity="0.9" />
          <path d="M 252 96 Q 256 99 255 104 Q 259 106 262 102 Q 266 99 264 95" fill={B[3]} opacity="0.75" />
          <ellipse cx="259" cy="100" rx="4" ry="9" fill="none" stroke={P.brassLight} strokeOpacity="0.35" strokeWidth="0.6" />
          <path d="M 249 104 A 10.5 10.5 0 0 0 266 94" fill="none" stroke={P.brassMid} strokeWidth="1.2" />

          <rect x="30" y="118" width="260" height="7" fill={`url(#${id("board")})`} />
          <rect x="30" y="125" width="260" height="6" fill={LIBRARY_NICHE_COLORS.c02} opacity="0.28" />

          {SPINES_BOT.map(([x, w, h, c, g]) => (
            <Spine key={`b${x}`} x={x} w={w} h={h} base={190} colour={B[c]} gilt={g} gild={P.brassMid} shadeId={id("spineShade")} />
          ))}
          <rect x="40" y="180" width="46" height="10" rx="1" fill={B[4]} />
          <rect x="43" y="171" width="40" height="9" rx="1" fill={B[0]} />
          <rect x="46" y="163" width="34" height="8" rx="1" fill={B[2]} />
          <line x1="43" y1="175.5" x2="83" y2="175.5" stroke={P.brassMid} strokeOpacity="0.5" strokeWidth="0.7" />
          {/* Rolled map */}
          <rect x="98" y="182" width="44" height="8" rx="4" fill={LIBRARY_NICHE_COLORS.c17} opacity="0.75" />
          <ellipse cx="142" cy="186" rx="2.6" ry="4" fill={LIBRARY_NICHE_COLORS.c18} opacity="0.8" />
          <line x1="112" y1="182" x2="112" y2="190" stroke={P.ribbon} strokeWidth="1.4" opacity="0.8" />

          <rect x="30" y="190" width="260" height="7" fill={`url(#${id("board")})`} />
          <rect x="30" y="197" width="260" height="6" fill={LIBRARY_NICHE_COLORS.c02} opacity="0.28" />

          {/* Depth: dim the back case, then let the lamp light it */}
          <rect x="30" y="20" width="260" height="240" fill={P.dim} opacity={on ? P.dimOn : P.dimOff} />
          <rect x="30" y="20" width="260" height="240" fill={`url(#${id("halo")})`} style={{ mixBlendMode: "screen" }} />

          <rect x="30" y="20" width="26" height="240" fill={`url(#${id("sideShadeL")})`} />
          <rect x="264" y="20" width="26" height="240" fill={`url(#${id("sideShadeR")})`} />
          <rect x="30" y="20" width="260" height="60" fill={`url(#${id("topShade")})`} />
        </g>

        {/* Desk light pool + soft volumetric cone falling from the cased-glass shade */}
        <ellipse cx="196" cy="257" rx="116" ry="16" fill={`url(#${id("pool")})`} />
        <path d="M 164 142 L 246 142 L 298 258 L 104 258 Z" fill={`url(#${id("cone")})`} opacity="0.82" />

        {/* 1. Sculpted leather book stack + open folio (tapered inset lines, zero drop-cap square) */}
        <ellipse cx="96" cy="259" rx="70" ry="4.8" fill={`url(#${id("softShadow")})`} opacity="0.78" />
        <ellipse cx="98" cy="259" rx="58" ry="2" fill={LIBRARY_NICHE_COLORS.c20} opacity="0.92" />
        {/* Bottom leather tome with raised brass spine bands & fanned gilt page block */}
        <rect x="34" y="244" width="126" height="15.5" rx="2.2" fill={B[1]} />
        <rect x="34" y="244" width="126" height="15.5" rx="2.2" fill={`url(#${id("spineShade")})`} opacity="0.52" />
        <rect x="148" y="246.5" width="10" height="10.5" rx="1" fill={LIBRARY_NICHE_COLORS.c21} />
        <g stroke={LIBRARY_NICHE_COLORS.c22} strokeWidth="0.65" opacity="0.75">
          <line x1="149" y1="249" x2="157" y2="249" />
          <line x1="149" y1="251.5" x2="157" y2="251.5" />
          <line x1="149" y1="254" x2="157" y2="254" />
        </g>
        <rect x="46" y="244" width="2.5" height="15.5" fill={`url(#${id("brassV")})`} opacity="0.78" />
        <rect x="52" y="244" width="1.2" height="15.5" fill={P.brassLight} opacity="0.55" />
        <rect x="136" y="244" width="2.5" height="15.5" fill={`url(#${id("brassV")})`} opacity="0.78" />
        {/* Second leather tome */}
        <rect x="42" y="231.5" width="112" height="12.5" rx="2" fill={B[0]} />
        <rect x="42" y="231.5" width="112" height="12.5" rx="2" fill={`url(#${id("spineShade")})`} opacity="0.46" />
        <rect x="144" y="233.5" width="8" height="8.5" rx="1" fill={LIBRARY_NICHE_COLORS.c23} />
        <line x1="145" y1="236" x2="151" y2="236" stroke={LIBRARY_NICHE_COLORS.c22} strokeWidth="0.6" />
        <line x1="145" y1="239" x2="151" y2="239" stroke={LIBRARY_NICHE_COLORS.c22} strokeWidth="0.6" />
        <rect x="54" y="231.5" width="2" height="12.5" fill={`url(#${id("brassV")})`} opacity="0.72" />
        <rect x="132" y="231.5" width="2" height="12.5" fill={`url(#${id("brassV")})`} opacity="0.72" />

        {/* Open folio boards + page-block thickness + curved parchment leaves */}
        <path d="M 38 228 Q 98 220 158 228 L 155 234 Q 98 228 41 234 Z" fill={LIBRARY_NICHE_COLORS.c24} stroke={P.trimHi} strokeOpacity="0.45" strokeWidth="0.7" />
        <path d="M 43 227 Q 71 215 98 223 L 98 231 Q 71 224 44 231 Z" fill={LIBRARY_NICHE_COLORS.c25} />
        <path d="M 98 223 Q 125 215 153 227 L 152 231 Q 125 224 98 231 Z" fill={LIBRARY_NICHE_COLORS.c26} />
        <path d="M 44 225 Q 72 200 98 214 L 98 228 Q 72 217 45 229 Z" fill={`url(#${id("pageL")})`} stroke={LIBRARY_NICHE_COLORS.c27} strokeWidth="0.6" />
        <path d="M 98 214 Q 124 200 152 225 L 151 229 Q 124 217 98 228 Z" fill={`url(#${id("pageR")})`} stroke={LIBRARY_NICHE_COLORS.c27} strokeWidth="0.6" />
        <line x1="98" y1="214" x2="98" y2="228" stroke={LIBRARY_NICHE_COLORS.c28} strokeOpacity="0.65" strokeWidth="0.9" />
        {/* Tapered script lines strictly inset within curved left & right pages */}
        <g stroke={LIBRARY_NICHE_COLORS.c29} strokeOpacity="0.44" strokeWidth="0.8" strokeLinecap="round" fill="none">
          <path d="M 66 213.5 Q 79 211.5 91 215" />
          <path d="M 60 217.5 Q 76 215.2 91 218.5" />
          <path d="M 55 221.5 Q 73 219 90 222" />
          <path d="M 105 215 Q 117 211.5 130 213.5" />
          <path d="M 105 218.5 Q 120 215.2 136 217.5" />
          <path d="M 106 222 Q 123 219 141 221.5" />
        </g>
        {/* Draped silk ribbon bookmark */}
        <path d="M 97.5 215 C 100 229 105 241 102 254 L 97.5 250 L 93 254 C 94.5 241 95.5 229 97.5 215 Z" fill={P.ribbon} />
        <path d="M 97.5 215 C 99 229 102 240 100.5 251" stroke={LIBRARY_NICHE_COLORS.c30} strokeOpacity="0.5" strokeWidth="0.8" fill="none" />

        {/* 2. Faceted cut-glass inkwell + sculpted notched feather quill */}
        <ellipse cx="174" cy="259" rx="14" ry="3.2" fill={`url(#${id("softShadow")})`} opacity="0.78" />
        <path d="M 163 258 L 165 245 L 174 242 L 183 245 L 185 258 Z" fill={`url(#${id("inkGlass")})`} stroke={LIBRARY_NICHE_COLORS.c31} strokeOpacity="0.45" strokeWidth="0.8" />
        <polygon points="165,245 174,242 174,258 163,258" fill={LIBRARY_NICHE_COLORS.c32} opacity="0.18" />
        <line x1="167.5" y1="246.5" x2="166.5" y2="256" stroke={LIBRARY_NICHE_COLORS.c33} strokeOpacity="0.55" strokeWidth="1" strokeLinecap="round" />
        <rect x="169" y="238" width="10" height="5.5" rx="1.2" fill={`url(#${id("brass")})`} />
        <ellipse cx="174" cy="238" rx="5.5" ry="1.4" fill={P.brassLight} />
        <path d="M 175 239 C 180 218 188 198 199 182" stroke={LIBRARY_NICHE_COLORS.c34} strokeWidth="1.4" strokeLinecap="round" fill="none" />
        <path d="M 199 182 C 191 188 184 198 180 210 L 183 209 L 179 216 C 186 211 194 198 199 182 Z" fill={LIBRARY_NICHE_COLORS.c35} />
        <path d="M 199 182 C 202 191 197 204 186 218 L 188 211 L 183 222 C 190 213 196 200 199 182 Z" fill={LIBRARY_NICHE_COLORS.c36} />

        {/* 3. Sculpted cased-glass & cast-brass banker's lamp */}
        <ellipse cx="232" cy="259" rx="44" ry="4.6" fill={`url(#${id("softShadow")})`} opacity="0.82" />
        <ellipse cx="232" cy="259" rx="34" ry="2" fill={LIBRARY_NICHE_COLORS.c20} opacity="0.94" />
        <path d="M 198 254 L 266 254 L 270 259.5 L 194 259.5 Z" fill={`url(#${id("brass")})`} />
        <path d="M 205 245 Q 232 238 259 245 L 263 254 L 201 254 Z" fill={`url(#${id("brass")})`} />
        <path d="M 207 246 Q 232 240 257 246" fill="none" stroke={P.brassLight} strokeOpacity="0.72" strokeWidth="0.9" />
        <rect x="224" y="232" width="16" height="12" rx="2.5" fill={`url(#${id("brass")})`} />
        <line x1="224" y1="236" x2="240" y2="236" stroke={P.brassDark} strokeWidth="1" />
        <path d="M 232 233 L 232 148 C 232 126 223 118 208 118" fill="none" stroke={`url(#${id("brass")})`} strokeWidth="6" strokeLinecap="round" />
        <path d="M 230.2 232 L 230.2 150 C 230.2 130 222 121 210 120" fill="none" stroke={P.brassLight} strokeOpacity="0.58" strokeWidth="1.2" strokeLinecap="round" />
        <circle cx="208" cy="118" r="5.5" fill={`url(#${id("brass")})`} />
        <line x1="219" y1="142" x2="219" y2="180" stroke={P.brassLight} strokeWidth="1.2" strokeDasharray="1.8 1.8" />
        <path d="M 216.2 180 Q 219 178 221.8 180 L 221.2 186 Q 219 189 216.8 186 Z" fill={`url(#${id("brass")})`} />
        {on ? <ellipse cx="206" cy="141" rx="42" ry="16" fill={`url(#${id("bulbGlow")})`} /> : null}
        <ellipse cx="206" cy="140" rx="24" ry="6.5" fill={on ? P.glowCore : P.trimMid} />
        <path d="M 158 140 C 162 106 250 106 254 140 Z" fill={`url(#${id("shade")})`} stroke={P.shadeRim} strokeOpacity="0.78" strokeWidth="1.3" />
        <path d="M 171 127 C 185 113 224 111 241 121" fill="none" stroke={LIBRARY_NICHE_COLORS.c37} strokeOpacity="0.36" strokeWidth="2.6" strokeLinecap="round" />
        <path d="M 178 133 C 194 125 220 124 235 129" fill="none" stroke={LIBRARY_NICHE_COLORS.c37} strokeOpacity="0.14" strokeWidth="1.5" strokeLinecap="round" />
        <path d="M 156 140 Q 206 148 256 140" fill="none" stroke={`url(#${id("brass")})`} strokeWidth="2.8" strokeLinecap="round" />
        {on ? <path d="M 164 141.2 Q 206 147 248 141.2" fill="none" stroke={P.glowCore} strokeOpacity="0.85" strokeWidth="1.1" /> : null}

        {/* 4. Gold-rimmed porcelain teacup + rising steam */}
        <ellipse cx="288" cy="259" rx="20" ry="3.4" fill={`url(#${id("softShadow")})`} opacity="0.78" />
        {on ? (
          <g fill="none" stroke={LIBRARY_NICHE_COLORS.c38} strokeLinecap="round">
            <path d="M 284 234 C 280 225 288 218 283 208" strokeOpacity="0.18" strokeWidth="1.6" />
            <path d="M 291 232 C 295 223 288 215 293 205" strokeOpacity="0.14" strokeWidth="1.3" />
          </g>
        ) : null}
        <ellipse cx="288" cy="257" rx="17" ry="3.4" fill={`url(#${id("cup")})`} stroke={P.brassMid} strokeOpacity="0.55" strokeWidth="0.7" />
        <path d="M 276 256 Q 276 241 277.5 239 L 298.5 239 Q 300 241 300 256 Q 288 260 276 256 Z" fill={`url(#${id("cup")})`} />
        <ellipse cx="288" cy="239" rx="10.5" ry="2.4" fill={LIBRARY_NICHE_COLORS.c39} stroke={P.brassLight} strokeWidth="1" />
        <path d="M 282 238.5 Q 288 240.2 294 238.5" fill="none" stroke={LIBRARY_NICHE_COLORS.c40} strokeOpacity="0.45" strokeWidth="0.8" />
        <path d="M 299.5 243 C 306.5 243 306.5 251.5 299 251.5" fill="none" stroke={`url(#${id("cup")})`} strokeWidth="2.1" strokeLinecap="round" />
        <path d="M 278 247 Q 288 250 298 247" fill="none" stroke={P.brassMid} strokeOpacity="0.65" strokeWidth="0.9" />

        <rect x="6" y="250" width="308" height="10" fill={LIBRARY_NICHE_COLORS.c02} opacity="0.1" />
      </svg>
    </button>
  );
}

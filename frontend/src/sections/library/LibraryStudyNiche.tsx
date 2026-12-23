import { useEffect, useId, useState } from "react";

type RoomThemeKey = "ember" | "obsidian" | "alabaster" | "midnight" | "botanical";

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
    wallTop: "#120b08", wallBot: "#1e130e", recessTop: "#0b0705", recessBot: "#1a110c",
    trimHi: "#6b4630", trimMid: "#3f2819", trimLo: "#22150d", board: "#3a2417", boardHi: "#5c3a25",
    glowCore: "#fff1c9", glowMid: "#f2a65a", glowOuter: "#b85c3a",
    shadeHi: "#4f9a78", shadeTop: "#2a5e49", shadeBot: "#12352a", shadeRim: "#e8c77c",
    brassLight: "#f6dc98", brassMid: "#c4954a", brassDark: "#5e3f17",
    books: ["#6e2e20", "#2d4c3e", "#4a2c1c", "#8a6a2c", "#2f4a52", "#5a2531", "#3b2a1c"],
    ribbon: "#b8422c", dim: "#050302", dimOn: 0.42, dimOff: 0.72,
  },
  botanical: {
    wallTop: "#0b1611", wallBot: "#14261d", recessTop: "#07100c", recessBot: "#122219",
    trimHi: "#4d7a5e", trimMid: "#2d4f3f", trimLo: "#16291f", board: "#2b3d2c", boardHi: "#445e43",
    glowCore: "#f5f4cf", glowMid: "#b8cc82", glowOuter: "#5c8c64",
    shadeHi: "#5aa37e", shadeTop: "#275743", shadeBot: "#16382a", shadeRim: "#e6d899",
    brassLight: "#f0df9e", brassMid: "#b89f54", brassDark: "#5c4d24",
    books: ["#6e4e32", "#365e49", "#4a3a22", "#8a7a3c", "#2f5250", "#5a3a2e", "#3b3a24"],
    ribbon: "#b85c3a", dim: "#020604", dimOn: 0.4, dimOff: 0.7,
  },
  midnight: {
    wallTop: "#0b101d", wallBot: "#151f36", recessTop: "#070b15", recessBot: "#121a2e",
    trimHi: "#5a6f96", trimMid: "#344870", trimLo: "#1a2540", board: "#28344f", boardHi: "#3e4e70",
    glowCore: "#edf3ff", glowMid: "#94b4eb", glowOuter: "#4f72b5",
    shadeHi: "#4f6fa6", shadeTop: "#263c66", shadeBot: "#162440", shadeRim: "#dce6fa",
    brassLight: "#e3ebf8", brassMid: "#94a3bd", brassDark: "#495469",
    books: ["#593b52", "#2c4166", "#3a3048", "#7a6a4a", "#2f4a62", "#4b2b4a", "#2a3046"],
    ribbon: "#c46c52", dim: "#02040a", dimOn: 0.42, dimOff: 0.72,
  },
  obsidian: {
    wallTop: "#09090b", wallBot: "#141318", recessTop: "#060608", recessBot: "#121115",
    trimHi: "#5a5058", trimMid: "#38333b", trimLo: "#1c1a1f", board: "#2a2629", boardHi: "#433c40",
    glowCore: "#ffebd1", glowMid: "#e38c56", glowOuter: "#9e482b",
    shadeHi: "#5a3a2e", shadeTop: "#362520", shadeBot: "#1f1411", shadeRim: "#edb282",
    brassLight: "#f2b88a", brassMid: "#b56c42", brassDark: "#5c321c",
    books: ["#5c291e", "#2d2a33", "#3d1c15", "#7a5a3a", "#33303a", "#4a2228", "#2a2224"],
    ribbon: "#c75538", dim: "#020202", dimOn: 0.42, dimOff: 0.74,
  },
  alabaster: {
    wallTop: "#ffffff", wallBot: "#f6f6f8", recessTop: "#ececf0", recessBot: "#f4f4f7",
    trimHi: "#ffffff", trimMid: "#dcdce2", trimLo: "#bdbdc6", board: "#e6e6ec", boardHi: "#ffffff",
    glowCore: "#ffffff", glowMid: "#f6d8a8", glowOuter: "#d99d62",
    shadeHi: "#f8f4ec", shadeTop: "#ece6da", shadeBot: "#d4cbbd", shadeRim: "#cfa265",
    brassLight: "#f7e2b2", brassMid: "#c49452", brassDark: "#7a5828",
    books: ["#9e442c", "#3a6250", "#6e4b36", "#b88a3e", "#3d5c74", "#743b4a", "#5c4a3c"],
    ribbon: "#b85c3a", dim: "#161412", dimOn: 0.06, dimOff: 0.18,
  },
};

const LIGHT_NOOK: Partial<NookPalette> = {
  wallTop: "#dfd0bd",
  wallBot: "#ede2d3",
  recessTop: "#cbb9a2",
  recessBot: "#dccbb4",
  trimHi: "#c9b08f",
  trimMid: "#a88d6c",
  trimLo: "#8a6f50",
  board: "#9c7c58",
  boardHi: "#bb9a72",
  glowCore: "#fffaf0",
  glowMid: "#f5c47c",
  glowOuter: "#d99252",
  dim: "#2a1a0e",
  dimOn: 0.12,
  dimOff: 0.3,
};

function readTheme(): { room: RoomThemeKey; isLight: boolean } {
  if (typeof document === "undefined") return { room: "ember", isLight: false };
  const h = document.documentElement;
  const raw = (h.getAttribute("data-hw-theme") || "ember").toLowerCase();
  const room: RoomThemeKey =
    raw === "obsidian" || raw === "alabaster" || raw === "midnight" || raw === "botanical" ? raw : "ember";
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
        <rect x={x + 2} y={y + h * 0.32} width={w - 4} height={h * 0.22} rx="0.6" fill="#e9d6b5" fillOpacity="0.16" />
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
            <stop offset="0%" stopColor="#000" stopOpacity="0.62" />
            <stop offset="100%" stopColor="#000" stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("sideShadeR")} x1="1" y1="0" x2="0" y2="0">
            <stop offset="0%" stopColor="#000" stopOpacity="0.55" />
            <stop offset="100%" stopColor="#000" stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("topShade")} x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stopColor="#000" stopOpacity={theme.isLight ? 0.3 : 0.7} />
            <stop offset="100%" stopColor="#000" stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("spineShade")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor="#000" stopOpacity="0.35" />
            <stop offset="35%" stopColor="#fff" stopOpacity="0.1" />
            <stop offset="100%" stopColor="#000" stopOpacity="0.4" />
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
            <stop offset="0%" stopColor="#4e7094" />
            <stop offset="42%" stopColor="#19283b" />
            <stop offset="100%" stopColor="#080d14" />
          </linearGradient>
          <linearGradient id={id("pageL")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor="#bfa27a" />
            <stop offset="68%" stopColor={on ? "#fcf2dc" : "#e2d2b8"} />
            <stop offset="100%" stopColor="#9c805d" />
          </linearGradient>
          <linearGradient id={id("pageR")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor="#a88b66" />
            <stop offset="30%" stopColor={on ? "#fff9eb" : "#e6d8c0"} />
            <stop offset="100%" stopColor="#d4bc96" />
          </linearGradient>
          <linearGradient id={id("cup")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor="#9e8b74" />
            <stop offset="34%" stopColor="#faf3e6" />
            <stop offset="68%" stopColor="#e3d5be" />
            <stop offset="100%" stopColor="#85725c" />
          </linearGradient>
          <filter id={id("blur6")} x="-60%" y="-60%" width="220%" height="220%">
            <feGaussianBlur stdDeviation="6" />
          </filter>
          <filter id={id("blur2")} x="-40%" y="-40%" width="180%" height="180%">
            <feGaussianBlur stdDeviation="2" />
          </filter>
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
          <circle cx="224" cy="107" r="6" fill="#efe2c8" opacity="0.85" />
          <path d="M 224 103 L 224 107 L 227 108.5" stroke="#3a2417" strokeWidth="0.9" strokeLinecap="round" fill="none" />
          <path d="M 248 118 L 270 118 L 266 114 L 252 114 Z" fill={`url(#${id("brass")})`} opacity="0.85" />
          <line x1="259" y1="114" x2="259" y2="109" stroke={P.brassMid} strokeWidth="1.4" />
          <circle cx="259" cy="100" r="9" fill={B[4]} opacity="0.9" />
          <path d="M 252 96 Q 256 99 255 104 Q 259 106 262 102 Q 266 99 264 95" fill={B[3]} opacity="0.75" />
          <ellipse cx="259" cy="100" rx="4" ry="9" fill="none" stroke={P.brassLight} strokeOpacity="0.35" strokeWidth="0.6" />
          <path d="M 249 104 A 10.5 10.5 0 0 0 266 94" fill="none" stroke={P.brassMid} strokeWidth="1.2" />

          <rect x="30" y="118" width="260" height="7" fill={`url(#${id("board")})`} />
          <rect x="30" y="125" width="260" height="6" fill="#000" opacity="0.4" filter={`url(#${id("blur2")})`} />

          {SPINES_BOT.map(([x, w, h, c, g]) => (
            <Spine key={`b${x}`} x={x} w={w} h={h} base={190} colour={B[c]} gilt={g} gild={P.brassMid} shadeId={id("spineShade")} />
          ))}
          <rect x="40" y="180" width="46" height="10" rx="1" fill={B[4]} />
          <rect x="43" y="171" width="40" height="9" rx="1" fill={B[0]} />
          <rect x="46" y="163" width="34" height="8" rx="1" fill={B[2]} />
          <line x1="43" y1="175.5" x2="83" y2="175.5" stroke={P.brassMid} strokeOpacity="0.5" strokeWidth="0.7" />
          {/* Rolled map */}
          <rect x="98" y="182" width="44" height="8" rx="4" fill="#d9c3a0" opacity="0.75" />
          <ellipse cx="142" cy="186" rx="2.6" ry="4" fill="#b99e78" opacity="0.8" />
          <line x1="112" y1="182" x2="112" y2="190" stroke={P.ribbon} strokeWidth="1.4" opacity="0.8" />

          <rect x="30" y="190" width="260" height="7" fill={`url(#${id("board")})`} />
          <rect x="30" y="197" width="260" height="6" fill="#000" opacity="0.4" filter={`url(#${id("blur2")})`} />

          {/* Depth: dim the back case, then let the lamp light it */}
          <rect x="30" y="20" width="260" height="240" fill={P.dim} opacity={on ? P.dimOn : P.dimOff} />
          <rect x="30" y="20" width="260" height="240" fill={`url(#${id("halo")})`} style={{ mixBlendMode: "screen" }} />

          <rect x="30" y="20" width="26" height="240" fill={`url(#${id("sideShadeL")})`} />
          <rect x="264" y="20" width="26" height="240" fill={`url(#${id("sideShadeR")})`} />
          <rect x="30" y="20" width="260" height="60" fill={`url(#${id("topShade")})`} />
        </g>

        {/* Desk light pool + soft volumetric cone falling from the cased-glass shade */}
        <ellipse cx="196" cy="257" rx="116" ry="16" fill={`url(#${id("pool")})`} />
        <path d="M 164 142 L 246 142 L 298 258 L 104 258 Z" fill={`url(#${id("cone")})`} filter={`url(#${id("blur6")})`} style={{ mixBlendMode: "screen" }} />

        {/* 1. Sculpted leather book stack + open folio (tapered inset lines, zero drop-cap square) */}
        <ellipse cx="96" cy="259" rx="68" ry="4" fill="#040201" opacity="0.72" filter={`url(#${id("blur2")})`} />
        <ellipse cx="98" cy="259" rx="58" ry="2" fill="#020100" opacity="0.92" />
        {/* Bottom leather tome with raised brass spine bands & fanned gilt page block */}
        <rect x="34" y="244" width="126" height="15.5" rx="2.2" fill={B[1]} />
        <rect x="34" y="244" width="126" height="15.5" rx="2.2" fill={`url(#${id("spineShade")})`} opacity="0.52" />
        <rect x="148" y="246.5" width="10" height="10.5" rx="1" fill="#f0e2c6" />
        <g stroke="#b89f78" strokeWidth="0.65" opacity="0.75">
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
        <rect x="144" y="233.5" width="8" height="8.5" rx="1" fill="#f5e9d0" />
        <line x1="145" y1="236" x2="151" y2="236" stroke="#b89f78" strokeWidth="0.6" />
        <line x1="145" y1="239" x2="151" y2="239" stroke="#b89f78" strokeWidth="0.6" />
        <rect x="54" y="231.5" width="2" height="12.5" fill={`url(#${id("brassV")})`} opacity="0.72" />
        <rect x="132" y="231.5" width="2" height="12.5" fill={`url(#${id("brassV")})`} opacity="0.72" />

        {/* Open folio boards + page-block thickness + curved parchment leaves */}
        <path d="M 38 228 Q 98 220 158 228 L 155 234 Q 98 228 41 234 Z" fill="#2e130c" stroke={P.trimHi} strokeOpacity="0.45" strokeWidth="0.7" />
        <path d="M 43 227 Q 71 215 98 223 L 98 231 Q 71 224 44 231 Z" fill="#c9ae85" />
        <path d="M 98 223 Q 125 215 153 227 L 152 231 Q 125 224 98 231 Z" fill="#bda077" />
        <path d="M 44 225 Q 72 200 98 214 L 98 228 Q 72 217 45 229 Z" fill={`url(#${id("pageL")})`} stroke="#b89b72" strokeWidth="0.6" />
        <path d="M 98 214 Q 124 200 152 225 L 151 229 Q 124 217 98 228 Z" fill={`url(#${id("pageR")})`} stroke="#b89b72" strokeWidth="0.6" />
        <line x1="98" y1="214" x2="98" y2="228" stroke="#7d6140" strokeOpacity="0.65" strokeWidth="0.9" />
        {/* Tapered script lines strictly inset within curved left & right pages */}
        <g stroke="#5e4630" strokeOpacity="0.44" strokeWidth="0.8" strokeLinecap="round" fill="none">
          <path d="M 66 213.5 Q 79 211.5 91 215" />
          <path d="M 60 217.5 Q 76 215.2 91 218.5" />
          <path d="M 55 221.5 Q 73 219 90 222" />
          <path d="M 105 215 Q 117 211.5 130 213.5" />
          <path d="M 105 218.5 Q 120 215.2 136 217.5" />
          <path d="M 106 222 Q 123 219 141 221.5" />
        </g>
        {/* Draped silk ribbon bookmark */}
        <path d="M 97.5 215 C 100 229 105 241 102 254 L 97.5 250 L 93 254 C 94.5 241 95.5 229 97.5 215 Z" fill={P.ribbon} />
        <path d="M 97.5 215 C 99 229 102 240 100.5 251" stroke="#f08b6e" strokeOpacity="0.5" strokeWidth="0.8" fill="none" />

        {/* 2. Faceted cut-glass inkwell + sculpted notched feather quill */}
        <ellipse cx="174" cy="259" rx="13" ry="2.6" fill="#040201" opacity="0.72" filter={`url(#${id("blur2")})`} />
        <path d="M 163 258 L 165 245 L 174 242 L 183 245 L 185 258 Z" fill={`url(#${id("inkGlass")})`} stroke="#8cb2d4" strokeOpacity="0.45" strokeWidth="0.8" />
        <polygon points="165,245 174,242 174,258 163,258" fill="#6e99c2" opacity="0.18" />
        <line x1="167.5" y1="246.5" x2="166.5" y2="256" stroke="#e3f2ff" strokeOpacity="0.55" strokeWidth="1" strokeLinecap="round" />
        <rect x="169" y="238" width="10" height="5.5" rx="1.2" fill={`url(#${id("brass")})`} />
        <ellipse cx="174" cy="238" rx="5.5" ry="1.4" fill={P.brassLight} />
        <path d="M 175 239 C 180 218 188 198 199 182" stroke="#fff7e6" strokeWidth="1.4" strokeLinecap="round" fill="none" />
        <path d="M 199 182 C 191 188 184 198 180 210 L 183 209 L 179 216 C 186 211 194 198 199 182 Z" fill="#f7eedc" />
        <path d="M 199 182 C 202 191 197 204 186 218 L 188 211 L 183 222 C 190 213 196 200 199 182 Z" fill="#d9c9ae" />

        {/* 3. Sculpted cased-glass & cast-brass banker's lamp */}
        <ellipse cx="232" cy="259" rx="42" ry="3.8" fill="#040201" opacity="0.78" filter={`url(#${id("blur2")})`} />
        <ellipse cx="232" cy="259" rx="34" ry="2" fill="#020100" opacity="0.94" />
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
        {on ? <ellipse cx="206" cy="141" rx="34" ry="12" fill={P.glowCore} opacity="0.88" filter={`url(#${id("blur6")})`} /> : null}
        <ellipse cx="206" cy="140" rx="24" ry="6.5" fill={on ? P.glowCore : P.trimMid} />
        <path d="M 158 140 C 162 106 250 106 254 140 Z" fill={`url(#${id("shade")})`} stroke={P.shadeRim} strokeOpacity="0.78" strokeWidth="1.3" />
        <path d="M 171 127 C 185 113 224 111 241 121" fill="none" stroke="#ffffff" strokeOpacity="0.36" strokeWidth="2.6" strokeLinecap="round" />
        <path d="M 178 133 C 194 125 220 124 235 129" fill="none" stroke="#ffffff" strokeOpacity="0.14" strokeWidth="1.5" strokeLinecap="round" />
        <path d="M 156 140 Q 206 148 256 140" fill="none" stroke={`url(#${id("brass")})`} strokeWidth="2.8" strokeLinecap="round" />
        {on ? <path d="M 164 141.2 Q 206 147 248 141.2" fill="none" stroke={P.glowCore} strokeOpacity="0.85" strokeWidth="1.1" /> : null}

        {/* 4. Gold-rimmed porcelain teacup + rising steam */}
        <ellipse cx="288" cy="259" rx="18" ry="2.8" fill="#040201" opacity="0.72" filter={`url(#${id("blur2")})`} />
        {on ? (
          <g fill="none" stroke="#fff6e6" strokeLinecap="round" filter={`url(#${id("blur2")})`}>
            <path d="M 284 234 C 280 225 288 218 283 208" strokeOpacity="0.24" strokeWidth="1.6" />
            <path d="M 291 232 C 295 223 288 215 293 205" strokeOpacity="0.2" strokeWidth="1.3" />
          </g>
        ) : null}
        <ellipse cx="288" cy="257" rx="17" ry="3.4" fill={`url(#${id("cup")})`} stroke={P.brassMid} strokeOpacity="0.55" strokeWidth="0.7" />
        <path d="M 276 256 Q 276 241 277.5 239 L 298.5 239 Q 300 241 300 256 Q 288 260 276 256 Z" fill={`url(#${id("cup")})`} />
        <ellipse cx="288" cy="239" rx="10.5" ry="2.4" fill="#4f2814" stroke={P.brassLight} strokeWidth="1" />
        <path d="M 282 238.5 Q 288 240.2 294 238.5" fill="none" stroke="#f0a860" strokeOpacity="0.45" strokeWidth="0.8" />
        <path d="M 299.5 243 C 306.5 243 306.5 251.5 299 251.5" fill="none" stroke={`url(#${id("cup")})`} strokeWidth="2.1" strokeLinecap="round" />
        <path d="M 278 247 Q 288 250 298 247" fill="none" stroke={P.brassMid} strokeOpacity="0.65" strokeWidth="0.9" />

        <rect x="6" y="250" width="308" height="10" fill="#000" opacity="0.1" />
      </svg>
    </button>
  );
}

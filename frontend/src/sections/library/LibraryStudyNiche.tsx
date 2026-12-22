import { useEffect, useId, useState } from "react";

type RoomThemeKey = "ember" | "obsidian" | "midnight" | "botanical";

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
    raw === "obsidian" || raw === "midnight" || raw === "botanical" ? raw : "ember";
  const scheme = (h.getAttribute("data-theme") || h.getAttribute("data-hw-palette") || "dark").toLowerCase();
  return { room, isLight: scheme === "light" };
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
            <stop offset="30%" stopColor={P.brassLight} />
            <stop offset="62%" stopColor={P.brassMid} />
            <stop offset="100%" stopColor={P.brassDark} />
          </linearGradient>
          <linearGradient id={id("pageL")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor="#cdb48f" />
            <stop offset="70%" stopColor={on ? "#fdf3df" : "#e4d5bb"} />
            <stop offset="100%" stopColor="#b99e78" />
          </linearGradient>
          <linearGradient id={id("pageR")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor="#b99e78" />
            <stop offset="28%" stopColor={on ? "#fff8ea" : "#e8dac2"} />
            <stop offset="100%" stopColor="#d9c4a1" />
          </linearGradient>
          <linearGradient id={id("cup")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor="#b9a893" />
            <stop offset="40%" stopColor="#f3e9da" />
            <stop offset="100%" stopColor="#a8957d" />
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

        {/* Desk light pool + soft cone falling straight down from the shade */}
        <ellipse cx="206" cy="257" rx="104" ry="15" fill={`url(#${id("pool")})`} />
        <path d="M 172 142 L 248 142 L 296 258 L 120 258 Z" fill={`url(#${id("cone")})`} filter={`url(#${id("blur6")})`} style={{ mixBlendMode: "screen" }} />

        {/* Book stack + open folio */}
        <ellipse cx="102" cy="259" rx="66" ry="3.6" fill="#000" opacity="0.65" filter={`url(#${id("blur2")})`} />
        <rect x="42" y="245" width="122" height="15" rx="2" fill={B[1]} />
        <rect x="42" y="245" width="122" height="15" rx="2" fill={`url(#${id("spineShade")})`} opacity="0.4" />
        <rect x="156" y="247" width="7" height="11" rx="1" fill="#efe1c7" fillOpacity="0.8" />
        <line x1="54" y1="245" x2="54" y2="260" stroke={P.brassLight} strokeOpacity="0.6" strokeWidth="1.2" />
        <line x1="144" y1="245" x2="144" y2="260" stroke={P.brassLight} strokeOpacity="0.6" strokeWidth="1.2" />
        <rect x="48" y="233" width="110" height="12" rx="2" fill={B[0]} />
        <rect x="150" y="235" width="7" height="8" rx="1" fill="#efe1c7" fillOpacity="0.78" />
        <line x1="58" y1="233" x2="58" y2="245" stroke={P.brassMid} strokeOpacity="0.55" strokeWidth="1" />
        <path d="M 46 229 Q 103 223 160 229 L 157 235 Q 103 230 49 235 Z" fill="#3a1b13" />
        <path d="M 51 228 Q 77 206 103 218 L 103 231 Q 77 221 53 232 Z" fill={`url(#${id("pageL")})`} stroke="#ad9270" strokeWidth="0.6" />
        <path d="M 103 218 Q 129 206 155 228 L 153 232 Q 129 221 103 231 Z" fill={`url(#${id("pageR")})`} stroke="#ad9270" strokeWidth="0.6" />
        <path d="M 103 218 L 103 231" stroke="#8d7556" strokeOpacity="0.5" strokeWidth="0.7" />
        <g stroke="#6e5640" strokeOpacity="0.42" strokeWidth="0.85" strokeLinecap="round">
          <line x1="64" y1="217" x2="94" y2="219" />
          <line x1="62" y1="221" x2="96" y2="223.5" />
          <line x1="61" y1="225.5" x2="90" y2="227.5" />
          <line x1="112" y1="219" x2="142" y2="217" />
          <line x1="110" y1="223.5" x2="144" y2="221" />
          <line x1="114" y1="227.5" x2="140" y2="225.5" />
        </g>
        <path d="M 102 219 C 104 230 108 240 106 252 L 102 248 L 98 252 C 99 240 100 230 102 219 Z" fill={P.ribbon} />
        {/* Folded reading spectacles */}
        <g stroke={P.brassLight} strokeWidth="1" fill="none" opacity="0.9">
          <circle cx="132" cy="241" r="4.6" />
          <circle cx="143" cy="241" r="4.6" />
          <path d="M 136.6 240.4 Q 137.5 238.8 138.4 240.4" />
          <path d="M 127.4 241 L 120 243" />
        </g>

        {/* Inkwell + quill */}
        <ellipse cx="176" cy="259" rx="11" ry="2.4" fill="#000" opacity="0.6" filter={`url(#${id("blur2")})`} />
        <path d="M 167 259 L 167 248 Q 176 243 185 248 L 185 259 Z" fill="#1a2430" />
        <path d="M 167 248 Q 176 243 185 248" fill="none" stroke="#9fb6c8" strokeOpacity="0.4" strokeWidth="0.9" />
        <rect x="171" y="241" width="10" height="5" rx="1" fill={`url(#${id("brass")})`} />
        <path d="M 178 242 C 184 222 190 206 198 192" stroke="#efe5d3" strokeWidth="1.2" fill="none" />
        <path d="M 198 192 C 192 198 188 208 184 218 C 190 212 196 202 198 192 Z" fill="#efe5d3" opacity="0.92" />
        <path d="M 198 192 C 201 200 196 212 186 224 C 190 214 194 204 198 192 Z" fill="#d9cdb8" opacity="0.85" />

        {/* Banker's lamp */}
        <ellipse cx="236" cy="259" rx="44" ry="3.4" fill="#000" opacity="0.7" filter={`url(#${id("blur2")})`} />
        <path d="M 200 254 L 272 254 L 276 260 L 196 260 Z" fill={`url(#${id("brass")})`} />
        <path d="M 208 246 Q 236 239 264 246 L 268 254 L 204 254 Z" fill={`url(#${id("brass")})`} />
        <path d="M 210 247 Q 236 241 262 247" fill="none" stroke={P.brassLight} strokeOpacity="0.7" strokeWidth="0.8" />
        <rect x="229" y="235" width="14" height="11" rx="2" fill={`url(#${id("brass")})`} />
        <path d="M 236 237 L 236 150 C 236 130 228 122 214 122" fill="none" stroke={`url(#${id("brass")})`} strokeWidth="5.5" strokeLinecap="round" />
        <path d="M 234.6 236 L 234.6 152" stroke={P.brassLight} strokeOpacity="0.55" strokeWidth="1" />
        <circle cx="214" cy="122" r="5" fill={`url(#${id("brass")})`} />
        <line x1="222" y1="142" x2="222" y2="180" stroke={P.brassLight} strokeWidth="1.1" strokeDasharray="1.6 1.6" />
        <ellipse cx="222" cy="184" rx="2.6" ry="4" fill={`url(#${id("brass")})`} />
        {on ? <ellipse cx="210" cy="141" rx="30" ry="11" fill={P.glowCore} opacity="0.85" filter={`url(#${id("blur6")})`} /> : null}
        <ellipse cx="210" cy="140" rx="17" ry="5.5" fill={on ? P.glowCore : P.trimMid} />
        <path d="M 164 140 C 168 110 252 110 256 140 Z" fill={`url(#${id("shade")})`} stroke={P.shadeRim} strokeOpacity="0.7" strokeWidth="1.2" />
        <path d="M 176 128 C 188 116 226 114 242 123" fill="none" stroke="#fff" strokeOpacity="0.28" strokeWidth="2.2" strokeLinecap="round" />
        <path d="M 182 133 C 196 126 222 125 236 129" fill="none" stroke="#fff" strokeOpacity="0.1" strokeWidth="1.4" strokeLinecap="round" />
        <path d="M 162 140 Q 210 147 258 140" fill="none" stroke={P.brassLight} strokeWidth="2.4" strokeLinecap="round" />
        {on ? <path d="M 168 141 Q 210 146 252 141" fill="none" stroke={P.glowCore} strokeOpacity="0.8" strokeWidth="1.2" /> : null}

        {/* Teacup + saucer */}
        <ellipse cx="290" cy="259" rx="16" ry="2.6" fill="#000" opacity="0.6" filter={`url(#${id("blur2")})`} />
        <ellipse cx="290" cy="257" rx="15" ry="3.2" fill={`url(#${id("cup")})`} />
        <path d="M 279 256 Q 279 243 280 241 L 300 241 Q 301 243 301 256 Q 290 259 279 256 Z" fill={`url(#${id("cup")})`} />
        <ellipse cx="290" cy="241" rx="10" ry="2.2" fill="#4a2a18" />
        <path d="M 301 245 C 307 245 307 252 300 252" fill="none" stroke="#d8cab6" strokeWidth="1.6" />
        <path d="M 283 248 Q 290 250 297 248" stroke={P.ribbon} strokeOpacity="0.55" strokeWidth="0.9" fill="none" />

        <rect x="6" y="250" width="308" height="10" fill="#000" opacity="0.12" />
      </svg>
    </button>
  );
}

import { useEffect, useId, useMemo, useState } from "react";

type RoomThemeKey = "ember" | "obsidian" | "alabaster" | "midnight" | "botanical";

function parseThemeKey(val: string | null): RoomThemeKey | null {
  if (!val) return null;
  const low = val.toLowerCase();
  if (low === "ember" || low === "obsidian" || low === "alabaster" || low === "midnight" || low === "botanical") {
    return low;
  }
  return null;
}

function resolveRoomTheme(): RoomThemeKey {
  if (typeof document === "undefined") return "ember";
  const h = document.documentElement;
  const base: RoomThemeKey = parseThemeKey(h.getAttribute("data-hw-theme")) || "ember";
  const shelfAttr = h.getAttribute("data-hw-theme-shelf");
  return shelfAttr === "0" ? "ember" : parseThemeKey(shelfAttr) || base;
}

function resolveIsLightMode(): boolean {
  if (typeof document === "undefined") return false;
  const el = document.documentElement;
  return (
    el.getAttribute("data-theme") === "light" ||
    el.getAttribute("data-hw-palette") === "light" ||
    el.getAttribute("data-hw-scheme") === "light"
  );
}

function useRoomTheme(): RoomThemeKey {
  const [theme, setTheme] = useState<RoomThemeKey>(resolveRoomTheme);
  useEffect(() => {
    const obs = new MutationObserver(() => setTheme(resolveRoomTheme()));
    obs.observe(document.documentElement, {
      attributes: true,
      attributeFilter: ["data-hw-theme", "data-hw-theme-shelf"],
    });
    return () => obs.disconnect();
  }, []);
  return theme;
}

function useIsLightMode(): boolean {
  const [light, setLight] = useState<boolean>(resolveIsLightMode);
  useEffect(() => {
    const obs = new MutationObserver(() => setLight(resolveIsLightMode()));
    obs.observe(document.documentElement, {
      attributes: true,
      attributeFilter: ["data-theme", "data-hw-palette", "data-hw-scheme"],
    });
    return () => obs.disconnect();
  }, []);
  return light;
}

type ShelfPalette = {
  m0: string;
  m1: string;
  m2: string;
  m3: string;
  b0: string;
  b1: string;
  b2: string;
  cove0: string;
  cove1: string;
  rim: string;
  catchlight: string;
  rivet: string;
  shadow: string;
  shadowOp: number;
  creaseOp: number;
  f1: string;
  f2: string;
};

const DARK_PALETTES: Record<RoomThemeKey, ShelfPalette> = {
  ember: {
    m0: "#fff0cc", m1: "#e8be80", m2: "#a8743c", m3: "#4c2e14",
    b0: "#4e3426", b1: "#2c1b13", b2: "#140b08",
    cove0: "#120a07", cove1: "#24150e",
    rim: "#c99558", catchlight: "#fff4d8", rivet: "#4f3117",
    shadow: "#040201", shadowOp: 0.68, creaseOp: 0.88,
    f1: "#f0a875", f2: "#b85c3a",
  },
  botanical: {
    m0: "#fff0c2", m1: "#d9b26f", m2: "#8c682e", m3: "#453012",
    b0: "#4d3927", b1: "#2d2016", b2: "#160f0a",
    cove0: "#121a13", cove1: "#222e21",
    rim: "#cfa666", catchlight: "#fff6d6", rivet: "#453012",
    shadow: "#070a06", shadowOp: 0.62, creaseOp: 0.84,
    f1: "#ffd678", f2: "#b88c48",
  },
  obsidian: {
    m0: "#ffd2b4", m1: "#d47448", m2: "#8a3e22", m3: "#3a160a",
    b0: "#353542", b1: "#1d1d26", b2: "#0c0c12",
    cove0: "#07070c", cove1: "#161620",
    rim: "#b85c3a", catchlight: "#ffe4d0", rivet: "#3a160a",
    shadow: "#020205", shadowOp: 0.68, creaseOp: 0.88,
    f1: "#ff9e5c", f2: "#b85c3a",
  },
  alabaster: {
    m0: "#fff6dc", m1: "#cfa265", m2: "#996f38", m3: "#5c401b",
    b0: "#ffffff", b1: "#ececf0", b2: "#d2d2da",
    cove0: "#e2e2e8", cove1: "#f5f5f8",
    rim: "#b88a4f", catchlight: "#ffffff", rivet: "#6e4e24",
    shadow: "#3a3836", shadowOp: 0.16, creaseOp: 0.24,
    f1: "#f0c88c", f2: "#b85c3a",
  },
  midnight: {
    m0: "#edf5ff", m1: "#9bb8de", m2: "#567399", m3: "#253650",
    b0: "#3d5069", b1: "#222f42", b2: "#0f1622",
    cove0: "#0c131f", cove1: "#192436",
    rim: "#89a8d0", catchlight: "#ffffff", rivet: "#1e2c40",
    shadow: "#070b12", shadowOp: 0.44, creaseOp: 0.72,
    f1: "#ffe4a8", f2: "#4d78b8",
  },
};

const LIGHT_PALETTES: Record<RoomThemeKey, ShelfPalette> = {
  ember: {
    m0: "#f7e2be", m1: "#b8824c", m2: "#7d5128", m3: "#4d2f14",
    b0: "#d8c2a6", b1: "#b99a78", b2: "#8d6c4b",
    cove0: "#a88865", cove1: "#c4a889",
    rim: "#9e6b48", catchlight: "#fffaf0", rivet: "#5c3b1e",
    shadow: "#4e3622", shadowOp: 0.24, creaseOp: 0.34,
    f1: "#f0a875", f2: "#b85c3a",
  },
  botanical: {
    m0: "#faecc4", m1: "#b58c44", m2: "#785922", m3: "#4a3512",
    b0: "#d8cfb8", b1: "#bdae92", b2: "#968569",
    cove0: "#b4bfa8", cove1: "#ccd4c2",
    rim: "#9e7c3e", catchlight: "#fffbeb", rivet: "#574018",
    shadow: "#3c3a2c", shadowOp: 0.22, creaseOp: 0.30,
    f1: "#ffd678", f2: "#b88c48",
  },
  obsidian: {
    m0: "#f5c8ae", m1: "#b85c3a", m2: "#7e3b22", m3: "#4a2010",
    b0: "#dcd6ce", b1: "#c4bcb2", b2: "#9e958a",
    cove0: "#b5ada3", cove1: "#cfc8bf",
    rim: "#a85234", catchlight: "#fff5ee", rivet: "#5c2916",
    shadow: "#4a4038", shadowOp: 0.22, creaseOp: 0.32,
    f1: "#ff9e5c", f2: "#b85c3a",
  },
  alabaster: {
    m0: "#fff6dc", m1: "#cfa265", m2: "#996f38", m3: "#5c401b",
    b0: "#ffffff", b1: "#ececf0", b2: "#d2d2da",
    cove0: "#e2e2e8", cove1: "#f5f5f8",
    rim: "#b88a4f", catchlight: "#ffffff", rivet: "#6e4e24",
    shadow: "#3a3836", shadowOp: 0.16, creaseOp: 0.24,
    f1: "#f0c88c", f2: "#b85c3a",
  },
  midnight: {
    m0: "#ffffff", m1: "#7894ba", m2: "#4f6c94", m3: "#334a6b",
    b0: "#dce6f2", b1: "#c2d2e6", b2: "#9fb4cf",
    cove0: "#cfdbeb", cove1: "#e3ecf7",
    rim: "#6c8ab3", catchlight: "#ffffff", rivet: "#455e80",
    shadow: "#364b68", shadowOp: 0.20, creaseOp: 0.28,
    f1: "#ffe4a8", f2: "#4d78b8",
  },
};

/* ---- Exact 1:1 Botanical cubic-Bézier split-veined ivy leaf generator from approved mockup ---- */
type Pt = [number, number];
type CubicSeg = [Pt, Pt, Pt, Pt];
type LeafSpec = { x: number; y: number; rot: number; sc: number; sh: boolean };

function cubicPt(p0: Pt, p1: Pt, p2: Pt, p3: Pt, u: number): Pt {
  const m = 1 - u;
  return [
    m * m * m * p0[0] + 3 * m * m * u * p1[0] + 3 * m * u * u * p2[0] + u * u * u * p3[0],
    m * m * m * p0[1] + 3 * m * m * u * p1[1] + 3 * m * u * u * p2[1] + u * u * u * p3[1],
  ];
}

function cubicAng(p0: Pt, p1: Pt, p2: Pt, p3: Pt, u: number): number {
  const m = 1 - u;
  return (
    (Math.atan2(
      3 * m * m * (p1[1] - p0[1]) + 6 * m * u * (p2[1] - p1[1]) + 3 * u * u * (p3[1] - p2[1]),
      3 * m * m * (p1[0] - p0[0]) + 6 * m * u * (p2[0] - p1[0]) + 3 * u * u * (p3[0] - p2[0]),
    ) *
      180) /
    Math.PI
  );
}

function buildVineData(segs: CubicSeg[], count: number, size: number, flip: number) {
  let path = `M ${segs[0][0][0]} ${segs[0][0][1]}`;
  for (const [, p1, p2, p3] of segs) {
    path += ` C ${p1[0]} ${p1[1]}, ${p2[0]} ${p2[1]}, ${p3[0]} ${p3[1]}`;
  }
  const leaves: LeafSpec[] = [];
  for (const sh of [true, false]) {
    const n = sh ? Math.floor(count * 0.65) : count;
    for (let i = 1; i <= n; i++) {
      const gu = i / (n + 0.6);
      const si = Math.min(segs.length - 1, Math.floor(gu * segs.length));
      const lu = gu * segs.length - si;
      const [p0, p1, p2, p3] = segs[si];
      const [x, y] = cubicPt(p0, p1, p2, p3, lu);
      const ang = cubicAng(p0, p1, p2, p3, lu);
      const side = (i % 2 === 0 ? 1 : -1) * flip;
      leaves.push({
        x: x + (sh ? side * 4 : 0),
        y: y + (sh ? 3 : 0),
        rot: ang - 90 + side * (38 + (i % 3) * 10),
        sc: size * (1.06 - gu * 0.34) * (sh ? 0.92 : 1),
        sh,
      });
    }
  }
  return { path, leaves };
}

function BotanicalLeaf({ leaf }: { leaf: LeafSpec }) {
  return (
    <g transform={`translate(${leaf.x.toFixed(1)}, ${leaf.y.toFixed(1)}) rotate(${leaf.rot.toFixed(1)}) scale(${leaf.sc.toFixed(2)})`}>
      <path d="M 0 0 C -13 -3 -16 10 -9 18 C -5 22 -2 25 0 29 L 0 0 Z" fill={leaf.sh ? "#264733" : "#70a37d"} />
      <path d="M 0 0 C 13 -3 16 10 9 18 C 5 22 2 25 0 29 L 0 0 Z" fill={leaf.sh ? "#14291c" : "#396348"} />
      <path
        d="M 0 2 V 25 M 0 9 L -5 13 M 0 14 L 5 18"
        stroke={leaf.sh ? "#3d614a" : "#a4cfa9"}
        strokeOpacity={leaf.sh ? 0.28 : 0.54}
        strokeWidth="1.05"
      />
    </g>
  );
}

/**
 * Upper-corner architectural shelf overlays (1:1 port of approved mockups, zero layout shift).
 * - Walnut Hearth (ember): clean (brackets only)
 * - Botanical Study: full cubic-Bézier split-veined S-curve ivy vines + curling tendrils + firefly dewdrops
 * - Obsidian: full multi-plane 3D sculpted gothic basalt spandrels + flush side pilasters
 * - Midnight Slate: full curved machined gunmetal steel corner rail caps + top-center moonlight wash
 */
export function HomeShelfCorners({ compact = false }: { compact?: boolean }) {
  const theme = useRoomTheme();
  const isLight = useIsLightMode();
  const uid = useId().replace(/:/g, "");
  const id = (n: string) => `hw-shc-${uid}-${n}`;

  const vines = useMemo(
    () => ({
      topLeft: buildVineData(
        [
          [[0, 32], [46, 2], [92, 38], [148, 14]],
          [[148, 14], [198, -4], [234, 24], [268, 8]],
        ],
        10,
        0.78,
        1,
      ),
      sideLeft: buildVineData(
        [
          [[20, 14], [4, 68], [32, 118], [12, 174]],
          [[12, 174], [0, 218], [28, 252], [48, 268]],
        ],
        10,
        0.82,
        -1,
      ),
      topRight: buildVineData(
        [
          [[280, 30], [234, 2], [190, 34], [136, 12]],
          [[136, 12], [96, -4], [64, 20], [34, 8]],
        ],
        8,
        0.74,
        -1,
      ),
      sideRight: buildVineData(
        [
          [[260, 18], [276, 78], [248, 138], [266, 200]],
          [[266, 200], [274, 232], [250, 254], [230, 268]],
        ],
        8,
        0.76,
        1,
      ),
    }),
    [],
  );

  if (theme === "ember" || theme === "alabaster") return null;
  const P = isLight ? LIGHT_PALETTES[theme] : DARK_PALETTES[theme];

  return (
    <div className={`hw-shelf-corners hw-shelf-corners--${theme}${compact ? " is-compact" : ""}`} aria-hidden="true">
      {theme === "botanical" && (
        <>
          <div className="hw-shelf-ambient hw-shelf-ambient--botanical" />
          <svg className="hw-shelf-corner-svg hw-shelf-corner-svg--left hw-anim-vine-l" viewBox="0 0 280 280" width="280" height="280" fill="none">
            <defs>
              <radialGradient id={id("dewL")} cx="50%" cy="50%" r="50%">
                <stop offset="0%" stopColor="#fffce6" />
                <stop offset="35%" stopColor={P.f1} stopOpacity="0.9" />
                <stop offset="70%" stopColor={P.f2} stopOpacity="0.28" />
                <stop offset="100%" stopColor={P.f2} stopOpacity="0" />
              </radialGradient>
            </defs>
            <path d={vines.topLeft.path} stroke="#3a291c" strokeWidth="2.3" strokeLinecap="round" />
            {vines.topLeft.leaves.map((l, i) => <BotanicalLeaf key={`tl-${i}`} leaf={l} />)}
            <path d={vines.sideLeft.path} stroke="#3a291c" strokeWidth="2.3" strokeLinecap="round" />
            {vines.sideLeft.leaves.map((l, i) => <BotanicalLeaf key={`sl-${i}`} leaf={l} />)}
            <path d="M 216 12 C 210 34 222 50 214 66 C 208 74 218 80 222 72 M 48 268 C 60 270 68 260 60 256" stroke="#4f7d5b" strokeWidth="1.3" strokeLinecap="round" />
            <g className="hw-anim-dew"><circle cx="216" cy="70" r="10" fill={`url(#${id("dewL")})`} /><circle cx="216" cy="70" r="2.2" fill="#fff9dc" /></g>
            <g className="hw-anim-dew" style={{ animationDelay: "-1.2s" }}><circle cx="28" cy="112" r="10" fill={`url(#${id("dewL")})`} /><circle cx="28" cy="112" r="2.2" fill="#fff9dc" /></g>
            <g className="hw-anim-dew" style={{ animationDelay: "-2.1s" }}><circle cx="56" cy="264" r="10" fill={`url(#${id("dewL")})`} /><circle cx="56" cy="264" r="2.2" fill="#fff9dc" /></g>
          </svg>
          <svg className="hw-shelf-corner-svg hw-shelf-corner-svg--right hw-anim-vine-r" viewBox="0 0 280 280" width="280" height="280" fill="none">
            <defs>
              <radialGradient id={id("dewR")} cx="50%" cy="50%" r="50%">
                <stop offset="0%" stopColor="#fffce6" />
                <stop offset="35%" stopColor={P.f1} stopOpacity="0.9" />
                <stop offset="70%" stopColor={P.f2} stopOpacity="0.28" />
                <stop offset="100%" stopColor={P.f2} stopOpacity="0" />
              </radialGradient>
            </defs>
            <path d={vines.topRight.path} stroke="#3a291c" strokeWidth="2.3" strokeLinecap="round" />
            {vines.topRight.leaves.map((l, i) => <BotanicalLeaf key={`tr-${i}`} leaf={l} />)}
            <path d={vines.sideRight.path} stroke="#3a291c" strokeWidth="2.3" strokeLinecap="round" />
            {vines.sideRight.leaves.map((l, i) => <BotanicalLeaf key={`sr-${i}`} leaf={l} />)}
            <g className="hw-anim-dew" style={{ animationDelay: "-0.7s" }}><circle cx="258" cy="154" r="10" fill={`url(#${id("dewR")})`} /><circle cx="258" cy="154" r="2.2" fill="#fff9dc" /></g>
            <g className="hw-anim-dew" style={{ animationDelay: "-1.8s" }}><circle cx="242" cy="242" r="9" fill={`url(#${id("dewR")})`} /><circle cx="242" cy="242" r="2" fill="#fff9dc" /></g>
          </svg>
        </>
      )}

      {theme === "obsidian" && (
        <>
          {(["left", "right"] as const).map((side) => (
            <svg
              key={side}
              className={`hw-shelf-corner-svg hw-shelf-corner-svg--${side}`}
              viewBox="0 0 128 116"
              width="128"
              height="116"
              fill="none"
            >
              <defs>
                <linearGradient id={id(`obF-${side}`)} x1="0" y1="0" x2="1" y2="1">
                  <stop offset="0%" stopColor={P.b0} />
                  <stop offset="50%" stopColor={P.b1} />
                  <stop offset="100%" stopColor={P.b2} />
                </linearGradient>
                <linearGradient id={id(`obC-${side}`)} x1="0" y1="0" x2="1" y2="1">
                  <stop offset="0%" stopColor={P.cove0} />
                  <stop offset="100%" stopColor={P.cove1} />
                </linearGradient>
                <linearGradient id={id(`obM-${side}`)} x1="0" y1="0" x2="1" y2="1">
                  <stop offset="0%" stopColor={P.m0} />
                  <stop offset="40%" stopColor={P.m1} />
                  <stop offset="82%" stopColor={P.m2} />
                  <stop offset="100%" stopColor={P.m3} />
                </linearGradient>
                <linearGradient id={id(`obV-${side}`)} x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%" stopColor={P.m0} />
                  <stop offset="48%" stopColor={P.m1} />
                  <stop offset="100%" stopColor={P.m3} />
                </linearGradient>
                <filter id={id(`obD-${side}`)} x="-20%" y="-20%" width="150%" height="150%">
                  <feGaussianBlur stdDeviation="2.8" />
                </filter>
              </defs>
              <g transform={side === "right" ? "translate(128, 0) scale(-1, 1)" : undefined}>
                {/* 2-stage adaptive shadow */}
                <path d="M 10 0 H 122 C 82 6 50 20 28 48 C 13 68 6 90 0 110 V 10 A 10 10 0 0 1 10 0 Z" fill={P.shadow} opacity={P.shadowOp} filter={`url(#${id(`obD-${side}`)})`} />
                {/* Sculpted outer gothic spandrel */}
                <path d="M 10 0 H 112 C 74 5 44 17 24 42 C 11 58 5 76 0 98 V 10 A 10 10 0 0 1 10 0 Z" fill={`url(#${id(`obF-${side}`)})`} />
                {/* Recessed carved cove */}
                <path d="M 14 7 H 76 C 50 14 32 26 19 45 C 12 54 8 63 8 70 V 14 A 7 7 0 0 1 14 7 Z" fill={`url(#${id(`obC-${side}`)})`} stroke={`url(#${id(`obM-${side}`)})`} strokeOpacity="0.58" strokeWidth="1.1" />
                {/* Gothic lancet inner rib + faceted diamond medallion */}
                <path d="M 11 54 C 19 36 33 23 54 13" stroke={`url(#${id(`obM-${side}`)})`} strokeOpacity="0.62" strokeWidth="1.3" fill="none" />
                <path d="M 21 16 L 27.5 22.5 L 21 29 L 14.5 22.5 Z" fill={`url(#${id(`obM-${side}`)})`} />
                <circle cx="21" cy="22.5" r="1.3" fill={P.catchlight} />
                {/* Beveled metallic rim + bright specular catchlight */}
                <path d="M 112 0 C 74 5 44 17 24 42 C 11 58 5 76 0 98" stroke={`url(#${id(`obM-${side}`)})`} strokeWidth="2.3" fill="none" />
                <path d="M 109 1.2 C 73 6.2 44 18 24.5 42.5" stroke={P.catchlight} strokeOpacity="0.55" strokeWidth="0.85" fill="none" />
                {/* Corner rail strap with domed rivet */}
                <path d="M 10 1.4 A 8.6 8.6 0 0 0 1.4 10 V 96" stroke={`url(#${id(`obV-${side}`)})`} strokeWidth="2.8" strokeLinecap="round" fill="none" />
                <circle cx="6.2" cy="6.2" r="1.9" fill={P.rivet} />
                <circle cx="6.2" cy="6.2" r="1.4" fill={`url(#${id(`obM-${side}`)})`} />
                <circle cx="5.8" cy="5.8" r="0.55" fill={P.catchlight} opacity="0.85" />
              </g>
            </svg>
          ))}
        </>
      )}

      {theme === "midnight" && (
        <>
          <div className="hw-shelf-ambient hw-shelf-ambient--midnight" />
          {(["left", "right"] as const).map((side) => (
            <svg
              key={side}
              className={`hw-shelf-corner-svg hw-shelf-corner-svg--${side}`}
              viewBox="0 0 98 68"
              width="98"
              height="68"
              fill="none"
            >
              <defs>
                <linearGradient id={id(`msF-${side}`)} x1="0" y1="0" x2="1" y2="1">
                  <stop offset="0%" stopColor={P.b0} />
                  <stop offset="50%" stopColor={P.b1} />
                  <stop offset="100%" stopColor={P.b2} />
                </linearGradient>
                <linearGradient id={id(`msM-${side}`)} x1="0" y1="0" x2="1" y2="1">
                  <stop offset="0%" stopColor={P.m0} />
                  <stop offset="45%" stopColor={P.m1} />
                  <stop offset="85%" stopColor={P.m2} />
                  <stop offset="100%" stopColor={P.m3} />
                </linearGradient>
              </defs>
              <g transform={side === "right" ? "translate(98, 0) scale(-1, 1)" : undefined}>
                <path
                  d="M 10 0 H 94 V 11 H 15 A 5 5 0 0 0 10 16 V 64 H 0 V 10 A 10 10 0 0 1 10 0 Z"
                  fill={`url(#${id(`msF-${side}`)})`}
                  stroke={`url(#${id(`msM-${side}`)})`}
                  strokeOpacity="0.68"
                  strokeWidth="1.2"
                />
                <path
                  d="M 15 11 H 74 V 16 H 17 A 3 3 0 0 0 14 19 V 50 H 10 V 16 A 5 5 0 0 1 15 11 Z"
                  fill={P.cove0}
                  stroke={`url(#${id(`msM-${side}`)})`}
                  strokeOpacity="0.42"
                  strokeWidth="0.9"
                />
                <path d="M 12 1.2 H 92" stroke={P.catchlight} strokeOpacity="0.5" strokeWidth="0.8" />
                <circle cx="6.2" cy="6.2" r="2.0" fill={P.rivet} />
                <circle cx="6.2" cy="6.2" r="1.5" fill={P.m0} />
                <circle cx="5.7" cy="5.7" r="0.55" fill={P.catchlight} opacity="0.85" />
                <circle cx="86" cy="5.5" r="1.5" fill={P.m1} />
                <circle cx="5" cy="56" r="1.5" fill={P.m1} />
              </g>
            </svg>
          ))}
        </>
      )}
    </div>
  );
}

/**
 * Ledge-anchored upright 3D brackets + ledge inlays (1:1 port of approved mockups).
 * Always oriented RIGHT-SIDE-UP directly underneath the .cplank ledge to support the shelf.
 */
export function HomeShelfLedgeDecor() {
  const theme = useRoomTheme();
  const isLight = useIsLightMode();
  const uid = useId().replace(/:/g, "");
  const id = (n: string) => `hw-shl-${uid}-${n}`;
  const P = isLight ? LIGHT_PALETTES[theme] : DARK_PALETTES[theme];

  return (
    <div className={`hw-shelf-ledge-decor hw-shelf-ledge-decor--${theme}`} aria-hidden="true">
      {/* Obsidian: subtle bottom-up volcanic hearth glow + glowing ember seam strictly underneath .cplank */}
      {theme === "obsidian" && <div className="hw-shelf-obsidian-hearth" />}

      {/* Midnight Slate: full-width inlaid celestial vernier tick scale + centered lunar-phase bezel */}
      {theme === "midnight" && (
        <svg className="hw-shelf-lunar-bezel hw-anim-lunar" viewBox="0 0 880 12" width="880" height="12" fill="none">
          <g stroke={P.m1} strokeWidth="1">
            {Array.from({ length: 53 }, (_, i) => 24 + i * 16)
              .filter((x) => x < 326 || x > 554)
              .map((x, idx) => (
                <line
                  key={x}
                  x1={x}
                  y1={idx % 4 === 0 ? 2.5 : 4}
                  x2={x}
                  y2={idx % 4 === 0 ? 9.5 : 8}
                  strokeOpacity={idx % 4 === 0 ? 0.56 : 0.28}
                />
              ))}
          </g>
          <rect x="334" y="2.2" width="212" height="7.6" rx="3.8" fill={P.cove0} stroke={P.m1} strokeOpacity="0.54" strokeWidth="1" />
          <circle cx="388" cy="6" r="2.6" stroke={P.m1} strokeWidth="1" />
          <path d="M 416 3.4 A 2.6 2.6 0 0 0 416 8.6 A 1.5 2.6 0 0 1 416 3.4 Z" fill={P.m0} />
          <circle cx="440" cy="6" r="3" fill={P.catchlight} />
          <path d="M 464 3.4 A 2.6 2.6 0 0 1 464 8.6 A 1.5 2.6 0 0 0 464 3.4 Z" fill={P.m0} />
          <circle cx="492" cy="6" r="2.6" stroke={P.m1} strokeWidth="1" />
        </svg>
      )}

      {/* Four sculpted 3D corbel bracket architectures — full Dark & Light adaptive */}
      {(["left", "right"] as const).map((side) => (
        <svg
          key={side}
          className={`hw-shelf-bracket hw-shelf-bracket--${side}`}
          viewBox="0 0 130 76"
          width="130"
          height="76"
          fill="none"
        >
          <defs>
            <linearGradient id={id(`bF-${side}`)} x1="0" y1="0" x2="1" y2="1">
              <stop offset="0%" stopColor={P.b0} />
              <stop offset="48%" stopColor={P.b1} />
              <stop offset="100%" stopColor={P.b2} />
            </linearGradient>
            <linearGradient id={id(`bC-${side}`)} x1="0" y1="0" x2="1" y2="1">
              <stop offset="0%" stopColor={P.cove0} />
              <stop offset="100%" stopColor={P.cove1} />
            </linearGradient>
            <linearGradient id={id(`mH-${side}`)} x1="0" y1="0" x2="1" y2="1">
              <stop offset="0%" stopColor={P.m0} />
              <stop offset="32%" stopColor={P.m1} />
              <stop offset="68%" stopColor={P.m2} />
              <stop offset="100%" stopColor={P.m3} />
            </linearGradient>
            <linearGradient id={id(`mV-${side}`)} x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stopColor={P.m0} />
              <stop offset="42%" stopColor={P.m1} />
              <stop offset="100%" stopColor={P.m3} />
            </linearGradient>
            <filter id={id(`dr-${side}`)} x="-15%" y="-15%" width="140%" height="145%">
              <feGaussianBlur stdDeviation="2.6" />
            </filter>
          </defs>
          <g transform={side === "right" ? "translate(130, 0) scale(-1, 1)" : undefined}>
            {theme === "ember" && (
              <>
                {/* 2-stage shadow: soft angled cast + tight contact crease */}
                <path d="M 4 2 H 122 C 88 6 60 18 40 39 C 26 54 16 64 4 68 Z" fill={P.shadow} opacity={P.shadowOp} filter={`url(#${id(`dr-${side}`)})`} />
                <path d="M 0 0 H 118 V 4 H 0 Z" fill={P.shadow} opacity={P.creaseOp} />
                {/* Sculpted outer walnut/oak corbel */}
                <path d="M 0 0 H 116 C 84 4 58 15 38 35 C 24 49 14 59 0 64 Z" fill={`url(#${id(`bF-${side}`)})`} />
                {/* Recessed carved cove molding */}
                <path d="M 10 7 H 86 C 64 11 45 20 31 34 C 22 43 16 49 10 53 Z" fill={`url(#${id(`bC-${side}`)})`} stroke={`url(#${id(`mH-${side}`)})`} strokeOpacity="0.46" strokeWidth="0.9" />
                {/* Beveled outer brass/bronze trim + specular catchlight */}
                <path d="M 116 0 C 84 4 58 15 38 35 C 24 49 14 59 0 64" stroke={`url(#${id(`mH-${side}`)})`} strokeWidth="2.1" fill="none" />
                <path d="M 112 1.2 C 82 5.2 57 16 37.5 35.5" stroke={P.catchlight} strokeOpacity="0.52" strokeWidth="0.8" fill="none" />
                {/* Bookbinder S-scroll filigree */}
                <path d="M 14 48 C 16 26 36 13 78 10 C 78 10 56 14 42 24 C 31 32 25 40 22 46 C 19 50 13 48 14 42 C 15 37 21 35 24 38 C 26 40 24 43 21 43" fill="none" stroke={`url(#${id(`mH-${side}`)})`} strokeWidth="2.6" strokeLinecap="round" />
                <path d="M 16 44 C 19 25 38 14 74 11" fill="none" stroke={P.catchlight} strokeOpacity="0.48" strokeWidth="0.75" strokeLinecap="round" />
                {/* Engraved central diamond rosette */}
                <path d="M 33 21 L 38 25 L 33 29 L 28 25 Z" fill={`url(#${id(`mH-${side}`)})`} />
                <circle cx="33" cy="25" r="1.2" fill={P.catchlight} />
                {/* Flush wall mounting strap + domed catchlight rivets */}
                <rect x="0" y="0" width="7.5" height="63" fill={`url(#${id(`mV-${side}`)})`} />
                <line x1="7.5" y1="0" x2="7.5" y2="63" stroke={P.b2} strokeWidth="0.9" />
                <circle cx="3.8" cy="10" r="2.1" fill={P.rivet} />
                <circle cx="3.8" cy="10" r="1.6" fill={`url(#${id(`mH-${side}`)})`} />
                <circle cx="3.3" cy="9.4" r="0.6" fill={P.catchlight} opacity="0.85" />
                <circle cx="3.8" cy="52" r="2.1" fill={P.rivet} />
                <circle cx="3.8" cy="52" r="1.6" fill={`url(#${id(`mH-${side}`)})`} />
                <circle cx="3.3" cy="51.4" r="0.6" fill={P.catchlight} opacity="0.85" />
              </>
            )}

            {theme === "botanical" && (
              <>
                <path d="M 4 2 H 122 C 88 7 60 20 38 42 C 24 56 14 64 4 68 Z" fill={P.shadow} opacity={P.shadowOp} filter={`url(#${id(`dr-${side}`)})`} />
                <path d="M 0 0 H 118 V 4 H 0 Z" fill={P.shadow} opacity={P.creaseOp} />
                {/* Sculpted cedar/sage-oak conservatory arch corbel */}
                <path d="M 0 0 H 116 L 106 10 C 74 14 48 28 28 48 C 18 58 10 63 0 65 Z" fill={`url(#${id(`bF-${side}`)})`} />
                {/* Recessed botanical cove */}
                <path d="M 10 8 H 88 C 64 13 44 25 28 42 C 20 50 14 55 10 57 Z" fill={`url(#${id(`bC-${side}`)})`} stroke={`url(#${id(`mH-${side}`)})`} strokeOpacity="0.48" strokeWidth="0.95" />
                {/* Wrought-brass arch trim + specular catchlight */}
                <path d="M 116 0 L 106 10 C 74 14 48 28 28 48 C 18 58 10 63 0 65" stroke={`url(#${id(`mH-${side}`)})`} strokeWidth="2.1" fill="none" />
                <path d="M 104 11 C 73 15 47 29 27.5 48.5" stroke={P.catchlight} strokeOpacity="0.52" strokeWidth="0.8" fill="none" />
                {/* Conservatory trellis ribs & sculpted brass leaf */}
                <path d="M 14 49 C 24 28 48 16 82 12" stroke={`url(#${id(`mH-${side}`)})`} strokeWidth="2.2" strokeLinecap="round" fill="none" />
                <path d="M 22 10 L 36 32 M 44 10 L 54 24 M 66 10 L 72 17 M 12 30 L 42 10" stroke={`url(#${id(`mH-${side}`)})`} strokeOpacity="0.65" strokeWidth="1.25" />
                <path d="M 22 19 C 32 14 38 23 28 29 C 20 29 17 24 22 19 Z" fill={`url(#${id(`mH-${side}`)})`} />
                <path d="M 21 25 L 31 20" stroke={P.catchlight} strokeOpacity="0.6" strokeWidth="0.8" />
                {/* Flush riveted mounting strap */}
                <rect x="0" y="0" width="7.5" height="64" fill={`url(#${id(`mV-${side}`)})`} />
                <line x1="7.5" y1="0" x2="7.5" y2="64" stroke={P.b2} strokeWidth="0.9" />
                <circle cx="3.8" cy="10" r="2.1" fill={P.rivet} />
                <circle cx="3.8" cy="10" r="1.6" fill={`url(#${id(`mH-${side}`)})`} />
                <circle cx="3.3" cy="9.4" r="0.6" fill={P.catchlight} opacity="0.85" />
                <circle cx="3.8" cy="53" r="2.1" fill={P.rivet} />
                <circle cx="3.8" cy="53" r="1.6" fill={`url(#${id(`mH-${side}`)})`} />
                <circle cx="3.3" cy="52.4" r="0.6" fill={P.catchlight} opacity="0.85" />
              </>
            )}

            {theme === "obsidian" && (
              <>
                {/* 2-stage adaptive shadow (warm stone in Light, deep basalt in Dark) */}
                <path d="M 4 2 H 124 L 110 15 L 68 30 L 40 56 L 10 68 H 4 Z" fill={P.shadow} opacity={P.shadowOp} filter={`url(#${id(`dr-${side}`)})`} />
                <path d="M 0 0 H 118 V 4 H 0 Z" fill={P.shadow} opacity={P.creaseOp} />
                {/* Faceted chamfered basalt/limestone gothic corbel */}
                <path d="M 0 0 H 118 L 104 12 L 62 26 L 34 52 L 10 64 H 0 Z" fill={`url(#${id(`bF-${side}`)})`} />
                {/* Recessed gothic pointed-arch cove */}
                <path d="M 11 8 H 84 L 54 19 L 30 41 L 11 50 Z" fill={`url(#${id(`bC-${side}`)})`} stroke={`url(#${id(`mH-${side}`)})`} strokeOpacity="0.62" strokeWidth="1.1" />
                {/* Gothic lancet inner rib + faceted forge-copper diamond medallion */}
                <path d="M 13 42 L 38 22 L 72 11" stroke={`url(#${id(`mH-${side}`)})`} strokeOpacity="0.68" strokeWidth="1.5" fill="none" />
                <path d="M 27 16 L 34.5 22.5 L 27 29 L 19.5 22.5 Z" fill={`url(#${id(`mH-${side}`)})`} />
                <circle cx="27" cy="22.5" r="1.35" fill={P.catchlight} />
                {/* Beveled mitered copper/bronze trim + specular edge */}
                <path d="M 118 0 L 104 12 L 62 26 L 34 52 L 10 64" stroke={`url(#${id(`mH-${side}`)})`} strokeWidth="2.2" strokeLinejoin="miter" fill="none" />
                <path d="M 114 1.5 L 102 12 L 61 25.5 L 33.5 51" stroke={P.catchlight} strokeOpacity="0.52" strokeWidth="0.85" fill="none" />
                {/* Flush wall mounting strap + domed rivets */}
                <rect x="0" y="0" width="7.5" height="64" fill={`url(#${id(`mV-${side}`)})`} />
                <line x1="7.5" y1="0" x2="7.5" y2="64" stroke={P.b2} strokeWidth="0.9" />
                <circle cx="3.8" cy="10" r="2.1" fill={P.rivet} />
                <circle cx="3.8" cy="10" r="1.6" fill={`url(#${id(`mH-${side}`)})`} />
                <circle cx="3.3" cy="9.4" r="0.6" fill={P.catchlight} opacity="0.85" />
                <circle cx="3.8" cy="53" r="2.1" fill={P.rivet} />
                <circle cx="3.8" cy="53" r="1.6" fill={`url(#${id(`mH-${side}`)})`} />
                <circle cx="3.3" cy="52.4" r="0.6" fill={P.catchlight} opacity="0.85" />
              </>
            )}

            {theme === "alabaster" && (
              <>
                {/* Soft architectural daylight shadow */}
                <path d="M 4 2 H 120 C 84 6 58 18 38 40 C 24 55 14 62 4 66 Z" fill={P.shadow} opacity={P.shadowOp} filter={`url(#${id(`dr-${side}`)})`} />
                <path d="M 0 0 H 116 V 3.5 H 0 Z" fill={P.shadow} opacity={P.creaseOp} />
                {/* Honed Carrara marble classical gallery corbel */}
                <path d="M 0 0 H 116 L 108 9 C 76 13 50 26 30 46 C 20 56 12 61 0 64 Z" fill={`url(#${id(`bF-${side}`)})`} />
                {/* Recessed fluted marble cove */}
                <path d="M 11 8 H 84 C 60 13 42 24 27 40 C 19 48 14 53 11 55 Z" fill={`url(#${id(`bC-${side}`)})`} stroke={`url(#${id(`mH-${side}`)})`} strokeOpacity="0.52" strokeWidth="0.95" />
                {/* Clean classical scroll & brushed-brass fillet edge */}
                <path d="M 116 0 L 108 9 C 76 13 50 26 30 46 C 20 56 12 61 0 64" stroke={`url(#${id(`mH-${side}`)})`} strokeWidth="2.0" fill="none" />
                <path d="M 106 10 C 75 14 49 27 29.5 46.5" stroke={P.catchlight} strokeOpacity="0.88" strokeWidth="0.9" fill="none" />
                <path d="M 15 44 C 24 26 44 16 74 12" stroke={`url(#${id(`mH-${side}`)})`} strokeOpacity="0.65" strokeWidth="1.6" strokeLinecap="round" fill="none" />
                <circle cx="29" cy="24" r="3.4" fill={`url(#${id(`bF-${side}`)})`} stroke={`url(#${id(`mH-${side}`)})`} strokeWidth="1.25" />
                <circle cx="29" cy="24" r="1.2" fill={`url(#${id(`mH-${side}`)})`} />
                {/* Flush brushed-brass wall mounting strap + rivets */}
                <rect x="0" y="0" width="7.2" height="63" fill={`url(#${id(`mV-${side}`)})`} />
                <line x1="7.2" y1="0" x2="7.2" y2="63" stroke={P.b2} strokeWidth="0.85" />
                <circle cx="3.6" cy="10" r="2.0" fill={P.rivet} />
                <circle cx="3.6" cy="10" r="1.5" fill={`url(#${id(`mH-${side}`)})`} />
                <circle cx="3.1" cy="9.4" r="0.6" fill={P.catchlight} opacity="0.9" />
                <circle cx="3.6" cy="52" r="2.0" fill={P.rivet} />
                <circle cx="3.6" cy="52" r="1.5" fill={`url(#${id(`mH-${side}`)})`} />
                <circle cx="3.1" cy="51.4" r="0.6" fill={P.catchlight} opacity="0.9" />
              </>
            )}

            {theme === "midnight" && (
              <>
                <path d="M 4 2 H 122 V 19 H 86 V 39 H 50 V 63 H 4 Z" fill={P.shadow} opacity={P.shadowOp} filter={`url(#${id(`dr-${side}`)})`} />
                <path d="M 0 0 H 120 V 3.5 H 0 Z" fill={P.shadow} opacity={P.creaseOp} />
                {/* Stepped astronomical observatory steel truss */}
                <path d="M 0 0 H 120 V 16 L 114 18 H 84 V 36 L 78 38 H 48 V 60 L 42 63 H 0 Z" fill={`url(#${id(`bF-${side}`)})`} stroke={`url(#${id(`mH-${side}`)})`} strokeOpacity="0.58" strokeWidth="1.15" />
                {/* Recessed machined vernier channels */}
                <rect x="11" y="4.5" width="102" height="9" rx="1.5" fill={`url(#${id(`bC-${side}`)})`} stroke={`url(#${id(`mH-${side}`)})`} strokeOpacity="0.38" strokeWidth="0.8" />
                <rect x="11" y="21" width="66" height="12" rx="1.5" fill={`url(#${id(`bC-${side}`)})`} stroke={`url(#${id(`mH-${side}`)})`} strokeOpacity="0.36" strokeWidth="0.8" />
                <rect x="11" y="41" width="30" height="16" rx="1.5" fill={`url(#${id(`bC-${side}`)})`} stroke={`url(#${id(`mH-${side}`)})`} strokeOpacity="0.34" strokeWidth="0.8" />
                {/* Beveled astronomical lightening apertures with catchlight rings */}
                <circle cx="96" cy="9" r="3.4" fill={P.cove0} stroke={`url(#${id(`mH-${side}`)})`} strokeWidth="1.2" />
                <circle cx="60" cy="27" r="4.4" fill={P.cove0} stroke={`url(#${id(`mH-${side}`)})`} strokeWidth="1.25" />
                <circle cx="26" cy="49" r="5" fill={P.cove0} stroke={`url(#${id(`mH-${side}`)})`} strokeWidth="1.3" />
                <circle cx="26" cy="49" r="1.4" fill={P.catchlight} opacity="0.85" />
                {/* Specular top chamfer edge */}
                <path d="M 120 1.2 H 8 M 84 18.8 H 114 M 48 38.8 H 78" stroke={P.catchlight} strokeOpacity="0.45" strokeWidth="0.8" />
                {/* Flush riveted steel mounting strap */}
                <rect x="0" y="0" width="7.5" height="63" fill={`url(#${id(`mV-${side}`)})`} />
                <line x1="7.5" y1="0" x2="7.5" y2="63" stroke={P.b2} strokeWidth="0.9" />
                <circle cx="3.8" cy="10" r="2.1" fill={P.rivet} />
                <circle cx="3.8" cy="10" r="1.6" fill={`url(#${id(`mH-${side}`)})`} />
                <circle cx="3.3" cy="9.4" r="0.6" fill={P.catchlight} opacity="0.85" />
                <circle cx="3.8" cy="52" r="2.1" fill={P.rivet} />
                <circle cx="3.8" cy="52" r="1.6" fill={`url(#${id(`mH-${side}`)})`} />
                <circle cx="3.3" cy="51.4" r="0.6" fill={P.catchlight} opacity="0.85" />
              </>
            )}
          </g>
        </svg>
      ))}
    </div>
  );
}

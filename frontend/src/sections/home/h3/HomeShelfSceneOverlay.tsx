import { useEffect, useId, useMemo, useState } from "react";

type RoomThemeKey = "ember" | "obsidian" | "midnight" | "botanical";

function resolveRoomTheme(): RoomThemeKey {
  if (typeof document === "undefined") return "ember";
  const raw = (document.documentElement.getAttribute("data-hw-theme") || "ember").toLowerCase();
  return raw === "obsidian" || raw === "midnight" || raw === "botanical" ? raw : "ember";
}

function useRoomTheme(): RoomThemeKey {
  const [theme, setTheme] = useState<RoomThemeKey>(resolveRoomTheme);
  useEffect(() => {
    setTheme(resolveRoomTheme());
    const obs = new MutationObserver(() => setTheme(resolveRoomTheme()));
    obs.observe(document.documentElement, {
      attributes: true,
      attributeFilter: ["data-hw-theme"],
    });
    return () => obs.disconnect();
  }, []);
  return theme;
}

const PALETTES: Record<
  RoomThemeKey,
  { m0: string; m1: string; m2: string; m3: string; b0: string; b1: string; b2: string; s0: string; s1: string; rim: string; f1: string; f2: string }
> = {
  ember:     { m0: "#e8b48c", m1: "#b8744e", m2: "#6b3d26", m3: "#321a0f", b0: "#2a1912", b1: "#1b100b", b2: "#0e0805", s0: "#140b08", s1: "#080403", rim: "#8f5c42", f1: "#f0a875", f2: "#b85c3a" },
  botanical: { m0: "#fae6a8", m1: "#cfa666", m2: "#7a5926", m3: "#3d2b10", b0: "#4a3524", b1: "#2b1f15", b2: "#140e09", s0: "#1d150e", s1: "#090d0a", rim: "#bfa06b", f1: "#ffd678", f2: "#b88c48" },
  obsidian:  { m0: "#f5b494", m1: "#b85c3a", m2: "#6b2e1a", m3: "#2b1109", b0: "#2d2d36", b1: "#18181f", b2: "#09090d", s0: "#111116", s1: "#030305", rim: "#855240", f1: "#ff9e5c", f2: "#b85c3a" },
  midnight:  { m0: "#dce8f7", m1: "#89a8d0", m2: "#4a658a", m3: "#213047", b0: "#35465c", b1: "#1f2a3a", b2: "#0d131d", s0: "#141c28", s1: "#070a10", rim: "#7e9cc4", f1: "#ffe4a8", f2: "#4d78b8" },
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

  if (theme === "ember") return null;
  const P = PALETTES[theme];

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
              viewBox="0 0 128 240"
              width="128"
              height="240"
              fill="none"
            >
              <defs>
                <linearGradient id={id(`obF-${side}`)} x1="0" y1="0" x2="1" y2="1">
                  <stop offset="0%" stopColor={P.b0} />
                  <stop offset="50%" stopColor={P.b1} />
                  <stop offset="100%" stopColor={P.b2} />
                </linearGradient>
                <linearGradient id={id(`obS-${side}`)} x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%" stopColor={P.s0} />
                  <stop offset="100%" stopColor={P.s1} />
                </linearGradient>
                <linearGradient id={id(`obM-${side}`)} x1="0" y1="0" x2="1" y2="1">
                  <stop offset="0%" stopColor={P.m0} />
                  <stop offset="45%" stopColor={P.m1} />
                  <stop offset="85%" stopColor={P.m2} />
                  <stop offset="100%" stopColor={P.m3} />
                </linearGradient>
                <linearGradient id={id(`obV-${side}`)} x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%" stopColor={P.m0} />
                  <stop offset="50%" stopColor={P.m1} />
                  <stop offset="100%" stopColor={P.m3} />
                </linearGradient>
                <filter id={id(`obD-${side}`)} x="-20%" y="-20%" width="150%" height="150%">
                  <feGaussianBlur stdDeviation="3" />
                </filter>
              </defs>
              <g transform={side === "right" ? "translate(128, 0) scale(-1, 1)" : undefined}>
                <path d="M 10 0 H 124 C 82 6 50 20 28 48 C 13 68 6 90 0 112 V 10 A 10 10 0 0 1 10 0 Z" fill="#000000" opacity="0.72" filter={`url(#${id(`obD-${side}`)})`} />
                <path d="M 10 0 H 116 C 76 6 46 18 26 44 C 12 62 6 82 0 104 V 10 A 10 10 0 0 1 10 0 Z" fill={`url(#${id(`obS-${side}`)})`} />
                <path d="M 10 0 H 108 C 70 5 42 17 23 41 C 11 58 5 76 0 96 V 10 A 10 10 0 0 1 10 0 Z" fill={`url(#${id(`obF-${side}`)})`} />
                <path d="M 14 7 H 72 C 48 14 31 26 18 44 C 12 53 8 62 8 68 V 14 A 7 7 0 0 1 14 7 Z" fill="#040406" stroke={`url(#${id(`obM-${side}`)})`} strokeOpacity="0.56" strokeWidth="1.2" />
                <path d="M 108 0 C 70 5 42 17 23 41 C 11 58 5 76 0 96" stroke={`url(#${id(`obM-${side}`)})`} strokeWidth="2.4" fill="none" />
                <path d="M 106 1 C 70 6 42 18 23 42" stroke="#ffd4b8" strokeOpacity="0.5" strokeWidth="0.9" fill="none" />
                <path d="M 21 17 L 27 23 L 21 29 L 15 23 Z" fill={`url(#${id(`obM-${side}`)})`} />
                <path d="M 10 1.4 A 8.6 8.6 0 0 0 1.4 10 V 95" stroke={`url(#${id(`obV-${side}`)})`} strokeWidth="3" strokeLinecap="round" fill="none" />
                {/* Flush architectural dark stone pilaster descending to the ledge */}
                <rect x="0" y="96" width="7" height="144" fill={`url(#${id(`obF-${side}`)})`} />
                <line x1="7" y1="96" x2="7" y2="240" stroke={`url(#${id(`obM-${side}`)})`} strokeOpacity="0.34" strokeWidth="1" />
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
                  strokeOpacity="0.64"
                  strokeWidth="1.2"
                />
                <path
                  d="M 15 11 H 74 V 16 H 17 A 3 3 0 0 0 14 19 V 50 H 10 V 16 A 5 5 0 0 1 15 11 Z"
                  fill="#101826"
                  stroke={`url(#${id(`msM-${side}`)})`}
                  strokeOpacity="0.38"
                  strokeWidth="0.9"
                />
                <circle cx="6.2" cy="6.2" r="1.7" fill={P.m0} />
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
  const uid = useId().replace(/:/g, "");
  const id = (n: string) => `hw-shl-${uid}-${n}`;
  const P = PALETTES[theme];

  return (
    <div className={`hw-shelf-ledge-decor hw-shelf-ledge-decor--${theme}`} aria-hidden="true">
      {/* Obsidian: subtle bottom-up volcanic hearth glow + glowing ember seam strictly underneath .cplank */}
      {theme === "obsidian" && <div className="hw-shelf-obsidian-hearth" />}

      {/* Midnight Slate: full-width inlaid celestial vernier tick scale + centered lunar-phase bezel */}
      {theme === "midnight" && (
        <svg className="hw-shelf-lunar-bezel hw-anim-lunar" viewBox="0 0 880 12" width="880" height="12" fill="none">
          <g stroke="#89a8d0" strokeWidth="1">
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
          <rect x="334" y="2.2" width="212" height="7.6" rx="3.8" fill="#101826" stroke="#89a8d0" strokeOpacity="0.54" strokeWidth="1" />
          <circle cx="388" cy="6" r="2.6" stroke="#a8c0de" strokeWidth="1" />
          <path d="M 416 3.4 A 2.6 2.6 0 0 0 416 8.6 A 1.5 2.6 0 0 1 416 3.4 Z" fill="#c6d8f0" />
          <circle cx="440" cy="6" r="3" fill="#eef4fc" />
          <path d="M 464 3.4 A 2.6 2.6 0 0 1 464 8.6 A 1.5 2.6 0 0 0 464 3.4 Z" fill="#c6d8f0" />
          <circle cx="492" cy="6" r="2.6" stroke="#a8c0de" strokeWidth="1" />
        </svg>
      )}

      {/* Four genuinely distinct full-craft 3D bracket architectures anchored flush UNDER the ledge */}
      {(["left", "right"] as const).map((side) => (
        <svg
          key={side}
          className={`hw-shelf-bracket hw-shelf-bracket--${side}`}
          viewBox="0 0 106 48"
          width="106"
          height="48"
          fill="none"
        >
          <defs>
            <linearGradient id={id(`bF-${side}`)} x1="0" y1="0" x2="1" y2="1">
              <stop offset="0%" stopColor={P.b0} />
              <stop offset="50%" stopColor={P.b1} />
              <stop offset="100%" stopColor={P.b2} />
            </linearGradient>
            <linearGradient id={id(`bS-${side}`)} x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stopColor={P.s0} />
              <stop offset="100%" stopColor={P.s1} />
            </linearGradient>
            <linearGradient id={id(`mH-${side}`)} x1="0" y1="0" x2="1" y2="1">
              <stop offset="0%" stopColor={P.m0} />
              <stop offset="45%" stopColor={P.m1} />
              <stop offset="85%" stopColor={P.m2} />
              <stop offset="100%" stopColor={P.m3} />
            </linearGradient>
            <linearGradient id={id(`mV-${side}`)} x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stopColor={P.m0} />
              <stop offset="50%" stopColor={P.m1} />
              <stop offset="100%" stopColor={P.m3} />
            </linearGradient>
            <filter id={id(`dr-${side}`)} x="-20%" y="-20%" width="150%" height="150%">
              <feGaussianBlur stdDeviation="3" />
            </filter>
          </defs>
          <g transform={side === "right" ? "translate(106, 0) scale(-1, 1)" : undefined}>
            {theme === "ember" && (
              <>
                <path d="M 6 2 H 102 C 74 5 52 14 36 30 C 26 40 16 45 6 47 Z" fill="#000000" opacity="0.65" filter={`url(#${id(`dr-${side}`)})`} />
                <path d="M 8 0 H 98 C 70 4 48 12 32 28 C 22 38 14 44 6 46 H 0 V 0 Z" fill={`url(#${id(`bS-${side}`)})`} />
                <path d="M 0 0 H 88 C 62 3 42 11 26 27 C 17 36 11 42 0 44 Z" fill={`url(#${id(`bF-${side}`)})`} />
                <path d="M 88 0 C 62 3 42 11 26 27 C 17 36 11 42 0 44" stroke={P.rim} strokeOpacity="0.52" strokeWidth="1.4" />
                <path d="M 8 36 C 10 17 30 7 70 5 C 48 9 32 18 24 30 C 21 35 15 35 14 30 C 13 26 18 23 21 26" stroke={`url(#${id(`mH-${side}`)})`} strokeWidth="2.8" strokeLinecap="round" />
                <rect x="0" y="0" width="5" height="44" fill={`url(#${id(`mV-${side}`)})`} />
                <circle cx="2.5" cy="8" r="1.5" fill={P.m0} />
                <circle cx="2.5" cy="36" r="1.5" fill={P.m1} />
              </>
            )}

            {theme === "botanical" && (
              <>
                <path d="M 0 0 H 102 L 94 10 C 60 12 34 26 12 46 H 0 Z" fill="#000000" opacity="0.6" filter={`url(#${id(`dr-${side}`)})`} />
                <rect x="0" y="0" width="98" height="7" fill={`url(#${id(`bF-${side}`)})`} />
                <rect x="0" y="0" width="7" height="44" fill={`url(#${id(`bF-${side}`)})`} />
                <path d="M 7 43 C 24 22 54 10 92 7" stroke={`url(#${id(`bF-${side}`)})`} strokeWidth="7.5" strokeLinecap="round" />
                <path d="M 7 42 C 24 21 54 9 92 6" stroke={`url(#${id(`mH-${side}`)})`} strokeWidth="2" strokeLinecap="round" />
                <path d="M 14 7 L 26 24 M 34 7 L 44 17 M 56 7 L 62 12 M 7 24 L 34 7 M 7 14 L 18 7" stroke={`url(#${id(`mH-${side}`)})`} strokeOpacity="0.78" strokeWidth="1.4" />
                <path d="M 16 14 C 24 10 28 18 20 22 C 14 22 12 18 16 14 Z" fill={P.m0} />
                <circle cx="3.5" cy="8" r="1.5" fill={P.m0} />
                <circle cx="3.5" cy="36" r="1.5" fill={P.m1} />
              </>
            )}

            {theme === "obsidian" && (
              <>
                <path d="M 6 2 H 102 L 92 12 L 56 24 L 34 44 L 8 47 Z" fill="#000000" opacity="0.65" filter={`url(#${id(`dr-${side}`)})`} />
                <path d="M 0 0 H 100 L 90 10 L 54 20 L 30 40 L 14 46 H 0 Z" fill={`url(#${id(`bS-${side}`)})`} />
                <path d="M 0 0 H 92 L 82 8 L 48 18 L 26 36 L 10 44 H 0 Z" fill={`url(#${id(`bF-${side}`)})`} />
                <path d="M 10 7 H 62 L 38 15 L 22 29 L 10 34 Z" fill="#040406" stroke={`url(#${id(`mH-${side}`)})`} strokeOpacity="0.65" strokeWidth="1.3" />
                <path d="M 92 0 L 82 8 L 48 18 L 26 36 L 10 44" stroke={`url(#${id(`mH-${side}`)})`} strokeWidth="2.2" strokeLinejoin="miter" />
                <path d="M 22 12 L 28 17 L 22 22 L 16 17 Z" fill={P.m0} />
                <rect x="0" y="0" width="5" height="44" fill={`url(#${id(`mV-${side}`)})`} />
              </>
            )}

            {theme === "midnight" && (
              <>
                <path d="M 0 0 H 104 V 13 H 72 V 27 H 42 V 44 H 0 Z" fill="#000000" opacity="0.65" filter={`url(#${id(`dr-${side}`)})`} />
                <rect x="0" y="0" width="102" height="12" fill={`url(#${id(`bF-${side}`)})`} stroke={`url(#${id(`mH-${side}`)})`} strokeOpacity="0.55" strokeWidth="1" />
                <rect x="0" y="12" width="70" height="14" fill={`url(#${id(`bF-${side}`)})`} stroke={`url(#${id(`mH-${side}`)})`} strokeOpacity="0.48" strokeWidth="1" />
                <rect x="0" y="26" width="40" height="17" fill={`url(#${id(`bF-${side}`)})`} stroke={`url(#${id(`mH-${side}`)})`} strokeOpacity="0.42" strokeWidth="1" />
                <circle cx="84" cy="6" r="3.2" fill="#090d14" stroke={P.m0} strokeWidth="1" />
                <circle cx="52" cy="19" r="4" fill="#090d14" stroke={P.m0} strokeWidth="1.1" />
                <circle cx="22" cy="34.5" r="4.5" fill="#090d14" stroke={P.m0} strokeWidth="1.1" />
                <rect x="0" y="0" width="6" height="43" fill={`url(#${id(`mV-${side}`)})`} />
                <circle cx="3" cy="6" r="1.4" fill="#090d14" />
                <circle cx="3" cy="36" r="1.4" fill="#090d14" />
              </>
            )}
          </g>
        </svg>
      ))}
    </div>
  );
}

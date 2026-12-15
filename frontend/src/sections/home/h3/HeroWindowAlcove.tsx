import { useEffect, useId, useRef, useState } from "react";

type RoomThemeKey = "ember" | "obsidian" | "midnight" | "botanical";

function resolveThemeState(): {
  windowTheme: RoomThemeKey;
  propTheme: RoomThemeKey;
} {
  if (typeof document === "undefined") {
    return { windowTheme: "ember", propTheme: "ember" };
  }
  const h = document.documentElement;
  const raw = (h.getAttribute("data-hw-theme") || "ember").toLowerCase();
  const valid: RoomThemeKey =
    raw === "obsidian" || raw === "midnight" || raw === "botanical" ? raw : "ember";
  const winOn = h.getAttribute("data-hw-theme-window") !== "0";
  const propOn = h.getAttribute("data-hw-theme-prop") !== "0";
  return {
    windowTheme: winOn ? valid : "ember",
    propTheme: propOn ? valid : "ember",
  };
}

/**
 * Right-flush arched window & shelf ledge prop resting on the Hero's 3D shelf.
 * Pure cohesive sculpted vector SVG craft across all Room Theme Packs
 * (Walnut Hearth, Obsidian, Midnight Slate, Botanical Study), with independent
 * window/prop toggles, GPU-composited ambient motion, and bespoke on-click FX.
 */
export function HeroWindowAlcove() {
  const uid = useId().replace(/:/g, "");
  const id = (name: string) => `hw-alcove-${uid}-${name}`;

  const [state, setState] = useState(resolveThemeState);
  const [propActive, setPropActive] = useState(false);
  const [winActive, setWinActive] = useState(false);
  const propTimer = useRef<number | null>(null);
  const winTimer = useRef<number | null>(null);

  useEffect(() => {
    setState(resolveThemeState());
    const obs = new MutationObserver(() => setState(resolveThemeState()));
    obs.observe(document.documentElement, {
      attributes: true,
      attributeFilter: ["data-hw-theme", "data-hw-theme-window", "data-hw-theme-prop"],
    });
    return () => obs.disconnect();
  }, []);

  const triggerProp = () => {
    setPropActive(false);
    if (propTimer.current !== null) window.clearTimeout(propTimer.current);
    requestAnimationFrame(() => {
      setPropActive(true);
      propTimer.current = window.setTimeout(() => {
        setPropActive(false);
        propTimer.current = null;
      }, 1350);
    });
  };

  const triggerWindow = () => {
    setWinActive(false);
    if (winTimer.current !== null) window.clearTimeout(winTimer.current);
    requestAnimationFrame(() => {
      setWinActive(true);
      winTimer.current = window.setTimeout(() => {
        setWinActive(false);
        winTimer.current = null;
      }, 1450);
    });
  };

  const { windowTheme, propTheme } = state;

  return (
    <div
      className={`alcove-scene${propActive ? " is-flaring" : ""}${winActive ? " is-win-burst" : ""}`}
      data-hw-alcove-scene={windowTheme}
      data-hw-alcove-prop={propTheme}
    >
      <svg
        className="alcove-scene-svg"
        viewBox="0 0 226 354"
        width="226"
        height="354"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
      >
        <defs>
          {/* Default Rainy Night */}
          <linearGradient id={id("sky")} x1="0" y1="0" x2="0.2" y2="1">
            <stop offset="0%" stopColor="#0b111a" />
            <stop offset="58%" stopColor="#131d2a" />
            <stop offset="100%" stopColor="#1c2737" />
          </linearGradient>
          <radialGradient id={id("moonB")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor="#f2dec0" stopOpacity="0.32" />
            <stop offset="46%" stopColor="#f2dec0" stopOpacity="0.09" />
            <stop offset="100%" stopColor="#f2dec0" stopOpacity="0" />
          </radialGradient>
          <radialGradient id={id("moonD")} cx="38%" cy="35%" r="65%">
            <stop offset="0%" stopColor="#fffaf0" />
            <stop offset="72%" stopColor="#f5ead6" />
            <stop offset="100%" stopColor="#d6c4a6" />
          </radialGradient>
          <linearGradient id={id("mist")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor="#192332" stopOpacity="0.74" />
            <stop offset="100%" stopColor="#192332" stopOpacity="0" />
          </linearGradient>

          {/* Obsidian Eclipse */}
          <linearGradient id={id("obSky")} x1="0" y1="0" x2="0.15" y2="1">
            <stop offset="0%" stopColor="#020204" />
            <stop offset="56%" stopColor="#0b0c13" />
            <stop offset="100%" stopColor="#181a26" />
          </linearGradient>
          <radialGradient id={id("obCorona")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor="#fff6e2" stopOpacity="0.58" />
            <stop offset="36%" stopColor="#d88b6c" stopOpacity="0.22" />
            <stop offset="68%" stopColor="#8a6c7a" stopOpacity="0.06" />
            <stop offset="100%" stopColor="#000000" stopOpacity="0" />
          </radialGradient>
          <linearGradient id={id("obMist")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor="#1f2230" stopOpacity="0.68" />
            <stop offset="100%" stopColor="#1f2230" stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("obWax")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor="#131318" />
            <stop offset="32%" stopColor="#2d2d37" />
            <stop offset="70%" stopColor="#1a1a21" />
            <stop offset="100%" stopColor="#0a0a0d" />
          </linearGradient>

          {/* Midnight Slate Harbor */}
          <linearGradient id={id("msSky")} x1="0" y1="0" x2="0.1" y2="1">
            <stop offset="0%" stopColor="#060b14" />
            <stop offset="54%" stopColor="#111e33" />
            <stop offset="100%" stopColor="#1f3454" />
          </linearGradient>
          <radialGradient id={id("msMoonHalo")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor="#dbe9ff" stopOpacity="0.34" />
            <stop offset="52%" stopColor="#7da8e8" stopOpacity="0.10" />
            <stop offset="100%" stopColor="#7da8e8" stopOpacity="0" />
          </radialGradient>
          <linearGradient id={id("msWater")} x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stopColor="#0a1324" />
            <stop offset="100%" stopColor="#060b14" />
          </linearGradient>
          <linearGradient id={id("msMetal")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor="#3b4d68" />
            <stop offset="42%" stopColor="#a3bce0" />
            <stop offset="78%" stopColor="#536889" />
            <stop offset="100%" stopColor="#293548" />
          </linearGradient>
          <linearGradient id={id("msGlass")} x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stopColor="#d1e4ff" stopOpacity="0.32" />
            <stop offset="100%" stopColor="#7fa2d8" stopOpacity="0.06" />
          </linearGradient>

          {/* Botanical Conservatory */}
          <linearGradient id={id("bsSky")} x1="0" y1="0" x2="0.15" y2="1">
            <stop offset="0%" stopColor="#06120d" />
            <stop offset="52%" stopColor="#10281e" />
            <stop offset="100%" stopColor="#1e4232" />
          </linearGradient>
          <radialGradient id={id("bsMoon")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor="#dfeedf" stopOpacity="0.28" />
            <stop offset="55%" stopColor="#8eb89b" stopOpacity="0.08" />
            <stop offset="100%" stopColor="#8eb89b" stopOpacity="0" />
          </radialGradient>
          <linearGradient id={id("bsMist")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor="#1d3e2e" stopOpacity="0.72" />
            <stop offset="100%" stopColor="#1d3e2e" stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("bsPot")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor="#6e321d" />
            <stop offset="40%" stopColor="#b85c3a" />
            <stop offset="80%" stopColor="#8b4126" />
            <stop offset="100%" stopColor="#4e2213" />
          </linearGradient>
          <radialGradient id={id("bsFly")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor="#fff6c4" stopOpacity="0.98" />
            <stop offset="45%" stopColor="#f0c05a" stopOpacity="0.38" />
            <stop offset="100%" stopColor="#f0c05a" stopOpacity="0" />
          </radialGradient>

          {/* Shared glass reflection & default incense */}
          <linearGradient id={id("glassGlint")} x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stopColor="#ffffff" stopOpacity="0.07" />
            <stop offset="35%" stopColor="#ffffff" stopOpacity="0.02" />
            <stop offset="100%" stopColor="#ffffff" stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("pot")} x1="0" y1="0" x2="1" y2="0.2">
            <stop offset="0%" stopColor="#2a1811" />
            <stop offset="32%" stopColor="#6b4634" />
            <stop offset="68%" stopColor="#482c1f" />
            <stop offset="100%" stopColor="#22120c" />
          </linearGradient>
          <linearGradient id={id("stick")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor="#3c281e" />
            <stop offset="70%" stopColor="#5d4234" />
            <stop offset="100%" stopColor="#877264" />
          </linearGradient>
          <radialGradient id={id("ember")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor="#ffe5a3" stopOpacity="0.98" />
            <stop offset="30%" stopColor="#e87747" stopOpacity="0.54" />
            <stop offset="65%" stopColor="#c84f26" stopOpacity="0.16" />
            <stop offset="100%" stopColor="#c84f26" stopOpacity="0" />
          </radialGradient>
          <linearGradient id={id("smoke")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor="#f3e2cf" stopOpacity="0.38" />
            <stop offset="52%" stopColor="#e6d3be" stopOpacity="0.16" />
            <stop offset="100%" stopColor="#e6d3be" stopOpacity="0" />
          </linearGradient>
          <filter id={id("bs")} x="-80%" y="-60%" width="260%" height="220%">
            <feGaussianBlur stdDeviation="2.4" />
          </filter>
          <filter id={id("bsoft")} x="-30%" y="-30%" width="160%" height="160%">
            <feGaussianBlur stdDeviation="5" />
          </filter>
          <filter id={id("b2")} x="-30%" y="-40%" width="160%" height="180%">
            <feGaussianBlur stdDeviation="1.8" />
          </filter>
          <clipPath id={id("arch")}>
            <path d="M 110 354 L 110 208 C 110 134 158 88 226 88 L 226 354 Z" />
          </clipPath>
        </defs>

        {/* Carved right-flush arch frame */}
        <path d="M 94 354 L 94 206 C 94 120 148 68 226 68 L 226 354 Z" fill="var(--ledge-drop)" opacity="0.85" />
        <path
          d="M 96 354 L 96 206 C 96 122 149 70 226 70"
          stroke="var(--ledge-edge)"
          strokeWidth="1.5"
          opacity="0.46"
        />
        <path d="M 102 354 L 102 207 C 102 127 153 78 226 78 L 226 354 Z" fill="var(--ledge-shade)" />
        <path d="M 107 354 L 107 208 C 107 131 156 84 226 84 L 226 354 Z" fill="var(--ledge-drop)" />

        {/* Interactive Pure Vector Window Scene */}
        <g clipPath={`url(#${id("arch")})`} className="alcove-win-hit" onClick={triggerWindow}>
          {/* 1. DEFAULT — Rainy Night */}
          {windowTheme === "ember" && (
            <>
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("sky")})`} />
              <circle className="alcove-moon-halo" cx="182" cy="148" r="50" fill={`url(#${id("moonB")})`} />
              <circle cx="182" cy="148" r="18" fill={`url(#${id("moonD")})`} opacity="0.9" />
              <g className="alcove-rain alcove-rain--a" stroke="#dce8f5" strokeLinecap="round" strokeWidth="1.25">
                <line x1="138" y1="88" x2="126" y2="128" />
                <line x1="168" y1="112" x2="156" y2="154" />
                <line x1="204" y1="94" x2="192" y2="134" />
                <line x1="130" y1="178" x2="116" y2="222" />
                <line x1="176" y1="186" x2="163" y2="230" />
                <line x1="214" y1="172" x2="201" y2="216" />
              </g>
              <g className="alcove-rain alcove-rain--b" stroke="#dce8f5" strokeLinecap="round" strokeWidth="1.05">
                <line x1="150" y1="96" x2="139" y2="134" />
                <line x1="190" y1="124" x2="179" y2="164" />
                <line x1="146" y1="202" x2="134" y2="242" />
                <line x1="198" y1="204" x2="186" y2="244" />
                <line x1="122" y1="136" x2="112" y2="172" />
              </g>
              <rect x="108" y="256" width="120" height="100" fill={`url(#${id("mist")})`} />
              <path
                d="M 108 354 L 108 310 L 124 310 L 124 296 L 140 296 L 140 314 L 156 314 L 156 288 L 172 288 L 172 312 L 186 312 L 196 248 L 206 312 L 226 312 L 226 354 Z"
                fill="#090d14"
                opacity="0.84"
              />
            </>
          )}

          {/* 2. OBSIDIAN — Sculpted Total Eclipse Over 3-Plane Volcanic Peaks */}
          {windowTheme === "obsidian" && (
            <>
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("obSky")})`} />
              {/* Subtle high-altitude veil clouds */}
              <path
                d="M 108 182 Q 144 166 178 178 T 226 168 L 226 196 L 108 196 Z"
                fill="#141724"
                opacity="0.45"
              />
              {/* Crisp multi-size twinkling starfield */}
              <g className="alcove-twinkle alcove-twinkle--a" fill="#fff7e6">
                <circle cx="130" cy="112" r="1.35" />
                <circle cx="154" cy="98" r="1.0" />
                <circle cx="212" cy="110" r="1.4" />
                <circle cx="122" cy="172" r="1.1" />
                <circle cx="216" cy="186" r="1.0" />
              </g>
              <g className="alcove-twinkle alcove-twinkle--b" fill="#e8d4bc">
                <circle cx="144" cy="136" r="1.0" />
                <circle cx="164" cy="196" r="0.95" />
                <circle cx="198" cy="204" r="1.15" />
                <circle cx="128" cy="212" r="0.9" />
              </g>
              {/* Layered Solar/Lunar Eclipse + Animated Corona */}
              <circle className="alcove-eclipse-pulse" cx="182" cy="148" r="56" fill={`url(#${id("obCorona")})`} />
              <circle cx="182" cy="148" r="22.5" stroke="#d88b6c" strokeOpacity="0.34" strokeWidth="3.2" />
              <circle cx="182" cy="148" r="20" stroke="#fff6e2" strokeWidth="1.9" opacity="0.95" />
              <circle cx="182" cy="148" r="18.6" fill="#050508" />
              {/* Distant mountain ridge (Plane 1) */}
              <path
                d="M 108 354 L 108 274 L 132 246 L 154 268 L 184 226 L 210 256 L 226 238 L 226 354 Z"
                fill="#131622"
              />
              <path
                d="M 132 246 L 154 268 L 184 226 L 210 256 L 226 238"
                stroke="#e8dfd4"
                strokeOpacity="0.22"
                strokeWidth="1"
              />
              {/* Valley mist layer */}
              <rect x="108" y="256" width="120" height="98" fill={`url(#${id("obMist")})`} />
              {/* Mid mountain ridge (Plane 2) */}
              <path
                d="M 108 354 L 108 296 L 140 268 L 168 294 L 202 258 L 226 282 L 226 354 Z"
                fill="#0b0c12"
              />
              <path
                d="M 140 268 L 168 294 L 202 258 L 226 282"
                stroke="#d88b6c"
                strokeOpacity="0.18"
                strokeWidth="0.9"
              />
              {/* Foreground obsidian crags (Plane 3) */}
              <path
                d="M 108 354 L 108 318 L 136 298 L 164 316 L 196 292 L 226 312 L 226 354 Z"
                fill="#050508"
              />
              {/* On-click shooting star + diamond-ring flash */}
              <line
                className="alcove-shooting-star"
                x1="222"
                y1="100"
                x2="128"
                y2="178"
                stroke="#fff7e2"
                strokeWidth="2.1"
                strokeLinecap="round"
              />
              <circle className="alcove-diamond-ring" cx="198" cy="136" r="18" fill={`url(#${id("obCorona")})`} />
            </>
          )}

          {/* 3. MIDNIGHT SLATE — Sculpted Rainy Harbor Town & Steeples */}
          {windowTheme === "midnight" && (
            <>
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("msSky")})`} />
              {/* Soft layered indigo night clouds */}
              <path
                d="M 108 164 Q 134 150 160 160 T 226 154 L 226 184 L 108 184 Z"
                fill="#16253e"
                opacity="0.52"
              />
              {/* Crescent moon + soft cool halo */}
              <circle className="alcove-moon-halo" cx="186" cy="138" r="42" fill={`url(#${id("msMoonHalo")})`} />
              <path
                d="M 190 122 A 15 15 0 1 0 197 151 A 11.5 11.5 0 1 1 190 122 Z"
                fill="#e6f0ff"
                opacity="0.92"
              />
              {/* Distant cathedral spire & rooftops (Plane 1) */}
              <path
                d="M 108 316 L 108 264 L 126 254 L 144 264 L 144 274 L 164 274 L 174 220 L 184 274 L 204 274 L 214 256 L 226 264 L 226 316 Z"
                fill="#121e33"
              />
              {/* Foreground harbor town facades (Plane 2) */}
              <path
                d="M 108 318 L 108 278 L 122 270 L 136 278 L 136 286 L 154 274 L 172 286 L 172 262 L 194 252 L 212 262 L 212 282 L 226 274 L 226 318 Z"
                fill="#0b1322"
              />
              {/* Warm amber & cool slate lit apartment windows */}
              <g fill="#f5c97a" opacity="0.88">
                <rect x="116" y="284" width="3.5" height="5" rx="0.5" />
                <rect x="124" y="284" width="3.5" height="5" rx="0.5" />
                <rect x="150" y="290" width="3.5" height="5" rx="0.5" />
                <rect x="158" y="290" width="3.5" height="5" rx="0.5" />
                <rect x="180" y="268" width="4" height="5.5" rx="0.5" />
                <rect x="190" y="268" width="4" height="5.5" rx="0.5" />
                <rect x="180" y="280" width="4" height="5.5" rx="0.5" />
                <rect x="190" y="294" width="4" height="5.5" rx="0.5" />
                <rect x="216" y="288" width="3.5" height="5" rx="0.5" />
              </g>
              <g fill="#8ab8f7" opacity="0.48">
                <rect x="124" y="296" width="3.5" height="5" rx="0.5" />
                <rect x="190" y="280" width="4" height="5.5" rx="0.5" />
                <rect x="158" y="302" width="3.5" height="5" rx="0.5" />
              </g>
              {/* Harbor water + animated warm window reflections */}
              <rect x="108" y="316" width="120" height="38" fill={`url(#${id("msWater")})`} />
              <line x1="108" y1="316" x2="226" y2="316" stroke="#7da8e8" strokeOpacity="0.24" strokeWidth="1" />
              <g className="alcove-harbor-glint" stroke="#f5c97a" strokeLinecap="round" strokeWidth="1.4">
                <line x1="118" y1="324" x2="130" y2="324" />
                <line x1="178" y1="326" x2="196" y2="326" />
                <line x1="150" y1="334" x2="164" y2="334" />
                <line x1="182" y1="340" x2="194" y2="340" />
                <line x1="210" y1="332" x2="222" y2="332" />
              </g>
              {/* Two-layer diagonal rain streaks */}
              <g className="alcove-rain alcove-rain--a" stroke="#cfe2ff" strokeLinecap="round" strokeWidth="1.2">
                <line x1="138" y1="88" x2="124" y2="134" />
                <line x1="172" y1="106" x2="158" y2="152" />
                <line x1="208" y1="92" x2="194" y2="138" />
                <line x1="130" y1="184" x2="116" y2="230" />
                <line x1="182" y1="190" x2="168" y2="236" />
                <line x1="216" y1="170" x2="202" y2="216" />
              </g>
              <g className="alcove-rain alcove-rain--b" stroke="#9fc1f5" strokeLinecap="round" strokeWidth="1.0">
                <line x1="154" y1="98" x2="142" y2="140" />
                <line x1="194" y1="126" x2="182" y2="168" />
                <line x1="146" y1="212" x2="134" y2="254" />
                <line x1="198" y1="218" x2="186" y2="260" />
              </g>
              {/* On-click sheet-lightning flash */}
              <rect className="alcove-lightning-flash" x="108" y="84" width="120" height="272" fill="#d9ebff" />
            </>
          )}

          {/* 4. BOTANICAL STUDY — Sculpted Moonlit Conservatory & Fireflies */}
          {windowTheme === "botanical" && (
            <>
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("bsSky")})`} />
              {/* Soft filtered moonlight glow */}
              <circle className="alcove-moon-halo" cx="188" cy="144" r="54" fill={`url(#${id("bsMoon")})`} />
              {/* Distant misty forest canopy silhouettes (Plane 1) */}
              <path
                d="M 108 354 L 108 262 C 122 246 142 250 156 268 C 172 238 198 232 226 254 L 226 354 Z"
                fill="#0d2219"
              />
              <rect x="108" y="254" width="120" height="100" fill={`url(#${id("bsMist")})`} />
              {/* Brass Victorian glasshouse mullions + curved arch tracery */}
              <g stroke="#cfa666" strokeOpacity="0.30" strokeWidth="1.35">
                <line x1="168" y1="88" x2="168" y2="354" />
                <line x1="110" y1="204" x2="226" y2="204" />
                <line x1="110" y1="280" x2="226" y2="280" />
                <path d="M 110 176 C 138 148 190 148 226 176" />
              </g>
              {/* Sculpted cascading ivy tendrils & individual leaves */}
              <path
                d="M 146 88 C 138 122 154 156 144 198 M 196 88 C 204 124 188 160 198 210 M 124 148 C 120 178 130 202 122 228"
                stroke="#091a12"
                strokeWidth="2.1"
                strokeLinecap="round"
              />
              <g fill="#0c2217">
                <ellipse cx="139" cy="116" rx="8.5" ry="4" transform="rotate(-28 139 116)" />
                <ellipse cx="154" cy="134" rx="8.5" ry="4" transform="rotate(24 154 134)" />
                <ellipse cx="141" cy="158" rx="7.5" ry="3.8" transform="rotate(-22 141 158)" />
                <ellipse cx="152" cy="182" rx="7" ry="3.5" transform="rotate(26 152 182)" />
                <ellipse cx="190" cy="122" rx="8.5" ry="4" transform="rotate(28 190 122)" />
                <ellipse cx="206" cy="146" rx="8.5" ry="4" transform="rotate(-20 206 146)" />
                <ellipse cx="192" cy="174" rx="7.5" ry="3.8" transform="rotate(24 192 174)" />
                <ellipse cx="204" cy="198" rx="6.8" ry="3.4" transform="rotate(-24 204 198)" />
                <ellipse cx="118" cy="172" rx="7" ry="3.4" transform="rotate(-20 118 172)" />
                <ellipse cx="130" cy="198" rx="6.5" ry="3.2" transform="rotate(22 130 198)" />
              </g>
              {/* Foreground conservatory fern & foliage silhouettes (Plane 2) */}
              <path
                d="M 108 354 C 124 316 144 304 162 324 C 180 296 204 294 226 318 L 226 354 Z"
                fill="#07150f"
              />
              {/* Drifting golden fireflies */}
              <g className="alcove-firefly alcove-firefly--a">
                <circle cx="142" cy="242" r="10" fill={`url(#${id("bsFly")})`} />
                <circle cx="142" cy="242" r="2.1" fill="#fff8d6" />
              </g>
              <g className="alcove-firefly alcove-firefly--b">
                <circle cx="192" cy="186" r="11" fill={`url(#${id("bsFly")})`} />
                <circle cx="192" cy="186" r="2.2" fill="#fff8d6" />
              </g>
              <g className="alcove-firefly alcove-firefly--c">
                <circle cx="176" cy="286" r="9" fill={`url(#${id("bsFly")})`} />
                <circle cx="176" cy="286" r="1.9" fill="#fff8d6" />
              </g>
              {/* On-click rising firefly scatter */}
              <g className="alcove-firefly-burst">
                <circle cx="132" cy="272" r="2.2" fill="#fff6c4" />
                <circle cx="154" cy="252" r="2.6" fill="#ffe596" />
                <circle cx="174" cy="268" r="2.0" fill="#fff6c4" />
                <circle cx="196" cy="246" r="2.5" fill="#ffe596" />
                <circle cx="212" cy="278" r="2.1" fill="#fff6c4" />
                <circle cx="164" cy="232" r="2.3" fill="#fff6c4" />
              </g>
            </>
          )}

          {/* Subtle diagonal glass reflection + recessed arch vignette */}
          <polygon points="108,84 186,84 108,236" fill={`url(#${id("glassGlint")})`} pointerEvents="none" />
          <path
            d="M 110 354 L 110 208 C 110 134 158 88 226 88"
            stroke="#060302"
            strokeWidth="14"
            opacity="0.56"
            filter={`url(#${id("bsoft")})`}
          />
        </g>

        {/* Ledge Prop Slot (interactive click effects) */}
        {propTheme === "obsidian" && (
          <g className="alcove-incense-hit alcove-prop--candle" onClick={triggerProp}>
            <rect x="14" y="196" width="68" height="158" fill="transparent" />
            <ellipse cx="46" cy="350" rx="28" ry="5.5" fill="#000000" opacity="0.78" filter={`url(#${id("b2")})`} />
            <path d="M 20 340 L 72 340 L 67 350 C 58 353 34 353 25 350 Z" fill="#1d1d24" stroke="#6d6862" strokeWidth="1" />
            <rect x="31" y="258" width="30" height="82" rx="4" fill={`url(#${id("obWax")})`} stroke="#454552" strokeWidth="0.9" />
            <line x1="38" y1="264" x2="38" y2="336" stroke="#ffffff" strokeOpacity="0.09" strokeWidth="1" />
            <line x1="46" y1="264" x2="46" y2="336" stroke="#ffffff" strokeOpacity="0.06" strokeWidth="1" />
            <line x1="54" y1="264" x2="54" y2="336" stroke="#000000" strokeOpacity="0.45" strokeWidth="1" />
            <line x1="46" y1="258" x2="46" y2="248" stroke="#221916" strokeWidth="1.6" />
            <circle className="alcove-ember-halo" cx="46" cy="238" r="34" fill={`url(#${id("ember")})`} />
            <path className="alcove-candle-flame" d="M 46 218 C 53 229 54 240 46 249 C 38 240 39 229 46 218 Z" fill="#e87747" />
            <path className="alcove-candle-flame" d="M 46 227 C 50 233 50 240 46 245 C 42 240 42 233 46 227 Z" fill="#fff4cf" />
            <g className="alcove-prop-sparks">
              <circle cx="40" cy="222" r="1.5" fill="#ffe7ad" />
              <circle cx="52" cy="216" r="1.3" fill="#f3a45b" />
              <circle cx="46" cy="206" r="1.4" fill="#fff4cf" />
            </g>
          </g>
        )}

        {propTheme === "midnight" && (
          <g className="alcove-incense-hit alcove-prop--hourglass" onClick={triggerProp}>
            <rect x="14" y="232" width="68" height="122" fill="transparent" />
            <ellipse cx="48" cy="350" rx="28" ry="5" fill="#03060c" opacity="0.78" filter={`url(#${id("b2")})`} />
            <rect x="22" y="342" width="52" height="7" rx="3" fill={`url(#${id("msMetal")})`} />
            <rect x="22" y="248" width="52" height="7" rx="3" fill={`url(#${id("msMetal")})`} />
            <line x1="28" y1="255" x2="28" y2="342" stroke={`url(#${id("msMetal")})`} strokeWidth="2.4" />
            <line x1="68" y1="255" x2="68" y2="342" stroke={`url(#${id("msMetal")})`} strokeWidth="2.4" />
            <path
              d="M 32 255 C 32 280 45 291 45 298 C 45 305 32 316 32 342 L 64 342 C 64 316 51 305 51 298 C 51 291 64 280 64 255 Z"
              fill={`url(#${id("msGlass")})`}
              stroke="#a8c4ed"
              strokeOpacity="0.48"
              strokeWidth="1.1"
            />
            <path d="M 37 274 C 40 284 45 290 48 295 C 51 290 56 284 59 274 Z" fill="#e5be7e" opacity="0.9" />
            <line className="alcove-sand-stream" x1="48" y1="296" x2="48" y2="336" stroke="#fff0c2" strokeWidth="1.5" strokeDasharray="2 3" />
            <path d="M 35 341 C 39 325 45 320 48 320 C 51 320 57 325 61 341 Z" fill="#e5be7e" opacity="0.94" />
            <circle className="alcove-ember-halo" cx="48" cy="298" r="18" fill={`url(#${id("bsFly")})`} opacity="0.35" />
          </g>
        )}

        {propTheme === "botanical" && (
          <g className="alcove-incense-hit alcove-prop--fern" onClick={triggerProp}>
            <rect x="12" y="236" width="74" height="118" fill="transparent" />
            <ellipse cx="48" cy="350" rx="26" ry="5" fill="#040906" opacity="0.78" filter={`url(#${id("b2")})`} />
            <g className="alcove-fern-fronds">
              <g stroke="#649c76" strokeWidth="1.6" strokeLinecap="round">
                <path d="M 48 308 C 38 288 26 276 16 272" />
                <path d="M 48 308 C 42 282 36 262 34 248" />
                <path d="M 48 308 C 52 280 58 260 66 248" />
                <path d="M 48 308 C 60 288 72 276 82 272" />
              </g>
              <g fill="#4d8560">
                <ellipse cx="28" cy="280" rx="8" ry="3.5" transform="rotate(-35 28 280)" />
                <ellipse cx="38" cy="266" rx="8" ry="3.5" transform="rotate(-65 38 266)" />
                <ellipse cx="58" cy="264" rx="8" ry="3.5" transform="rotate(62 58 264)" />
                <ellipse cx="70" cy="280" rx="8" ry="3.5" transform="rotate(32 70 280)" />
                <ellipse cx="48" cy="286" rx="6" ry="12" />
              </g>
            </g>
            <g className="alcove-prop-sparks">
              <circle cx="32" cy="264" r="1.8" fill="#fff6c4" />
              <circle cx="62" cy="256" r="2.0" fill="#ffe596" />
              <circle cx="48" cy="244" r="1.6" fill="#fff6c4" />
            </g>
            <path d="M 26 306 L 70 306 L 64 348 C 56 351 40 351 32 348 Z" fill={`url(#${id("bsPot")})`} />
            <rect x="23" y="300" width="50" height="9" rx="3" fill={`url(#${id("bsPot")})`} stroke="#e09a72" strokeOpacity="0.35" strokeWidth="0.9" />
          </g>
        )}

        {propTheme === "ember" && (
          <>
            <g filter={`url(#${id("bs")})`}>
              <path
                className="alcove-smoke alcove-smoke--a"
                d="M 38 184 C 24 158 52 134 36 106 C 24 84 48 60 36 38"
                stroke={`url(#${id("smoke")})`}
                strokeWidth="7.5"
                strokeLinecap="round"
              />
              <path
                className="alcove-smoke alcove-smoke--b"
                d="M 36 178 C 50 152 28 128 44 100 C 54 80 34 58 42 36"
                stroke={`url(#${id("smoke")})`}
                strokeWidth="3.8"
                strokeLinecap="round"
                opacity="0.78"
              />
              <path
                className="alcove-smoke alcove-smoke--c"
                d="M 38 186 C 30 162 46 142 34 118 C 28 100 44 82 38 64"
                stroke={`url(#${id("smoke")})`}
                strokeWidth="5"
                strokeLinecap="round"
                opacity="0.52"
              />
            </g>
            <g className="alcove-incense-hit" onClick={triggerProp}>
              <rect x="18" y="176" width="66" height="178" fill="transparent" />
              <ellipse cx="54" cy="353" rx="28" ry="4.5" fill="#060302" opacity="0.72" filter={`url(#${id("b2")})`} />
              <path d="M 31 323 C 31 342 38 352 54 352 C 70 352 77 342 77 323 Z" fill={`url(#${id("pot")})`} />
              <path d="M 32.5 330 Q 54 336 75.5 330" stroke="#c99558" strokeWidth="1.3" opacity="0.58" fill="none" />
              <ellipse cx="54" cy="323" rx="23" ry="5.5" fill="#23130d" stroke="#c99558" strokeWidth="1.2" strokeOpacity="0.65" />
              <ellipse cx="54" cy="323.5" rx="15" ry="3.2" fill="#7a685b" opacity="0.82" />
              <path d="M 50.5 323 L 56 323 L 40.5 190 L 35.5 190 Z" fill={`url(#${id("stick")})`} />
              <circle className="alcove-ember-halo" cx="38" cy="189" r="20" fill={`url(#${id("ember")})`} />
              <ellipse className="alcove-ember-core" cx="38" cy="189" rx="3.4" ry="4.8" transform="rotate(-6 38 189)" fill="#e87747" />
              <circle className="alcove-ember-core" cx="38" cy="187.5" r="1.8" fill="#ffe8a8" />
            </g>
          </>
        )}
      </svg>
    </div>
  );
}

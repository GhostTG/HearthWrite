import { useEffect, useId, useRef, useState } from "react";
import { ALCOVE_COLORS } from "../../../tokens/palettes/heroWindowAlcove";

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
 * High-craft sculpted vector SVG scenes & physical props across all Room Theme
 * Packs, designed so each ambient animation & click interaction physically
 * illuminates and reacts with the scene and prop geometry.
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
      }, 2400);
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
      }, 1500);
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
            <stop offset="0%" stopColor={ALCOVE_COLORS.nightSky1} />
            <stop offset="58%" stopColor={ALCOVE_COLORS.nightSky2} />
            <stop offset="100%" stopColor={ALCOVE_COLORS.nightSky3} />
          </linearGradient>
          <radialGradient id={id("moonB")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor={ALCOVE_COLORS.moonBloom} stopOpacity="0.32" />
            <stop offset="46%" stopColor={ALCOVE_COLORS.moonBloom} stopOpacity="0.09" />
            <stop offset="100%" stopColor={ALCOVE_COLORS.moonBloom} stopOpacity="0" />
          </radialGradient>
          <radialGradient id={id("moonD")} cx="38%" cy="35%" r="65%">
            <stop offset="0%" stopColor={ALCOVE_COLORS.warmWhite} />
            <stop offset="72%" stopColor={ALCOVE_COLORS.moonDisc2} />
            <stop offset="100%" stopColor={ALCOVE_COLORS.moonDisc3} />
          </radialGradient>
          <linearGradient id={id("mist")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor={ALCOVE_COLORS.nightMist} stopOpacity="0.74" />
            <stop offset="100%" stopColor={ALCOVE_COLORS.nightMist} stopOpacity="0" />
          </linearGradient>

          {/* Obsidian Eclipse & Sculpted Basalt Pillar Candle */}
          <linearGradient id={id("obSky")} x1="0" y1="0" x2="0.15" y2="1">
            <stop offset="0%" stopColor={ALCOVE_COLORS.obsidianSky1} />
            <stop offset="52%" stopColor={ALCOVE_COLORS.obsidianSky2} />
            <stop offset="100%" stopColor={ALCOVE_COLORS.obsidianSky3} />
          </linearGradient>
          <radialGradient id={id("obCorona")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor={ALCOVE_COLORS.eclipseLight} stopOpacity="0.68" />
            <stop offset="32%" stopColor={ALCOVE_COLORS.eclipseCorona2} stopOpacity="0.26" />
            <stop offset="65%" stopColor={ALCOVE_COLORS.eclipseCorona3} stopOpacity="0.08" />
            <stop offset="100%" stopColor={ALCOVE_COLORS.black} stopOpacity="0" />
          </radialGradient>
          <linearGradient id={id("obMist")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor={ALCOVE_COLORS.obsidianMist} stopOpacity="0.72" />
            <stop offset="100%" stopColor={ALCOVE_COLORS.obsidianMist} stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("obWax")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={ALCOVE_COLORS.candleWax1} />
            <stop offset="28%" stopColor={ALCOVE_COLORS.candleWax2} />
            <stop offset="56%" stopColor={ALCOVE_COLORS.candleWax3} />
            <stop offset="82%" stopColor={ALCOVE_COLORS.candleWax4} />
            <stop offset="100%" stopColor={ALCOVE_COLORS.candleWax5} />
          </linearGradient>
          <radialGradient id={id("obWaxGlow")} cx="50%" cy="0%" r="90%">
            <stop offset="0%" stopColor={ALCOVE_COLORS.candleWaxGlow1} stopOpacity="0.58" />
            <stop offset="45%" stopColor={ALCOVE_COLORS.candleWaxGlow2} stopOpacity="0.20" />
            <stop offset="100%" stopColor={ALCOVE_COLORS.candleWaxGlow2} stopOpacity="0" />
          </radialGradient>
          <linearGradient id={id("obDish")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={ALCOVE_COLORS.candleDish1} />
            <stop offset="38%" stopColor={ALCOVE_COLORS.candleDish2} />
            <stop offset="72%" stopColor={ALCOVE_COLORS.candleDish3} />
            <stop offset="100%" stopColor={ALCOVE_COLORS.candleDish4} />
          </linearGradient>

          {/* Midnight Slate Harbor & Sculpted Brass-Steel Hourglass */}
          <linearGradient id={id("msSky")} x1="0" y1="0" x2="0.1" y2="1">
            <stop offset="0%" stopColor={ALCOVE_COLORS.harborSky1} />
            <stop offset="50%" stopColor={ALCOVE_COLORS.harborSky2} />
            <stop offset="100%" stopColor={ALCOVE_COLORS.harborSky3} />
          </linearGradient>
          <radialGradient id={id("msMoonHalo")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor={ALCOVE_COLORS.harborMoonHalo1} stopOpacity="0.38" />
            <stop offset="52%" stopColor={ALCOVE_COLORS.harborMoonHalo2} stopOpacity="0.12" />
            <stop offset="100%" stopColor={ALCOVE_COLORS.harborMoonHalo2} stopOpacity="0" />
          </radialGradient>
          <linearGradient id={id("msWater")} x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stopColor={ALCOVE_COLORS.harborWater1} />
            <stop offset="100%" stopColor={ALCOVE_COLORS.harborWater2} />
          </linearGradient>
          <linearGradient id={id("msMetal")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={ALCOVE_COLORS.hourglassMetal1} />
            <stop offset="28%" stopColor={ALCOVE_COLORS.hourglassMetal2} />
            <stop offset="50%" stopColor={ALCOVE_COLORS.hourglassMetal3} />
            <stop offset="76%" stopColor={ALCOVE_COLORS.hourglassMetal4} />
            <stop offset="100%" stopColor={ALCOVE_COLORS.hourglassMetal5} />
          </linearGradient>
          <linearGradient id={id("msGlass")} x1="0" y1="0" x2="1" y2="0.6">
            <stop offset="0%" stopColor={ALCOVE_COLORS.hourglassGlass1} stopOpacity="0.34" />
            <stop offset="35%" stopColor={ALCOVE_COLORS.hourglassGlass2} stopOpacity="0.10" />
            <stop offset="75%" stopColor={ALCOVE_COLORS.hourglassGlass3} stopOpacity="0.06" />
            <stop offset="100%" stopColor={ALCOVE_COLORS.hourglassGlass4} stopOpacity="0.22" />
          </linearGradient>
          <linearGradient id={id("msSand")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={ALCOVE_COLORS.hourglassSand1} />
            <stop offset="42%" stopColor={ALCOVE_COLORS.hourglassSand2} />
            <stop offset="80%" stopColor={ALCOVE_COLORS.hourglassSand3} />
            <stop offset="100%" stopColor={ALCOVE_COLORS.hourglassSand4} />
          </linearGradient>

          {/* Botanical Conservatory & Terracotta Fern + Brass Lantern */}
          <linearGradient id={id("bsSky")} x1="0" y1="0" x2="0.15" y2="1">
            <stop offset="0%" stopColor={ALCOVE_COLORS.botanicalSky1} />
            <stop offset="50%" stopColor={ALCOVE_COLORS.botanicalSky2} />
            <stop offset="100%" stopColor={ALCOVE_COLORS.botanicalSky3} />
          </linearGradient>
          <linearGradient id={id("bsBeam")} x1="0.8" y1="0" x2="0.2" y2="1">
            <stop offset="0%" stopColor={ALCOVE_COLORS.botanicalBeam1} stopOpacity="0.18" />
            <stop offset="65%" stopColor={ALCOVE_COLORS.botanicalBeam2} stopOpacity="0.05" />
            <stop offset="100%" stopColor={ALCOVE_COLORS.botanicalBeam2} stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("bsMist")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor={ALCOVE_COLORS.botanicalMist} stopOpacity="0.74" />
            <stop offset="100%" stopColor={ALCOVE_COLORS.botanicalMist} stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("bsPot")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={ALCOVE_COLORS.plantPot1} />
            <stop offset="32%" stopColor={ALCOVE_COLORS.plantPot2} />
            <stop offset="68%" stopColor={ALCOVE_COLORS.plantPot3} />
            <stop offset="100%" stopColor={ALCOVE_COLORS.plantPot4} />
          </linearGradient>
          <linearGradient id={id("bsBrass")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={ALCOVE_COLORS.plantBrass1} />
            <stop offset="40%" stopColor={ALCOVE_COLORS.plantBrass2} />
            <stop offset="78%" stopColor={ALCOVE_COLORS.plantBrass3} />
            <stop offset="100%" stopColor={ALCOVE_COLORS.plantBrass4} />
          </linearGradient>
          <radialGradient id={id("bsFly")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor={ALCOVE_COLORS.fireflyGlow1} stopOpacity="0.98" />
            <stop offset="45%" stopColor={ALCOVE_COLORS.fireflyGlow2} stopOpacity="0.40" />
            <stop offset="100%" stopColor={ALCOVE_COLORS.fireflyGlow2} stopOpacity="0" />
          </radialGradient>

          {/* Shared glass reflection & default incense */}
          <linearGradient id={id("glassGlint")} x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stopColor={ALCOVE_COLORS.paperWhite} stopOpacity="0.08" />
            <stop offset="35%" stopColor={ALCOVE_COLORS.paperWhite} stopOpacity="0.02" />
            <stop offset="100%" stopColor={ALCOVE_COLORS.paperWhite} stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("pot")} x1="0" y1="0" x2="1" y2="0.2">
            <stop offset="0%" stopColor={ALCOVE_COLORS.incensePot1} />
            <stop offset="32%" stopColor={ALCOVE_COLORS.incensePot2} />
            <stop offset="68%" stopColor={ALCOVE_COLORS.incensePot3} />
            <stop offset="100%" stopColor={ALCOVE_COLORS.incensePot4} />
          </linearGradient>
          <linearGradient id={id("stick")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor={ALCOVE_COLORS.incenseStick1} />
            <stop offset="70%" stopColor={ALCOVE_COLORS.incenseStick2} />
            <stop offset="100%" stopColor={ALCOVE_COLORS.incenseStick3} />
          </linearGradient>
          <radialGradient id={id("ember")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor={ALCOVE_COLORS.incenseEmber1} stopOpacity="0.98" />
            <stop offset="30%" stopColor={ALCOVE_COLORS.flameOrange} stopOpacity="0.54" />
            <stop offset="65%" stopColor={ALCOVE_COLORS.incenseEmber3} stopOpacity="0.16" />
            <stop offset="100%" stopColor={ALCOVE_COLORS.incenseEmber3} stopOpacity="0" />
          </radialGradient>
          <linearGradient id={id("smoke")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor={ALCOVE_COLORS.incenseSmoke1} stopOpacity="0.38" />
            <stop offset="52%" stopColor={ALCOVE_COLORS.incenseSmoke2} stopOpacity="0.16" />
            <stop offset="100%" stopColor={ALCOVE_COLORS.incenseSmoke2} stopOpacity="0" />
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

        {/* Interactive Sculpted Vector Window Scene */}
        <g clipPath={`url(#${id("arch")})`} className="alcove-win-hit" onClick={triggerWindow}>
          {/* 1. DEFAULT — Rainy Night */}
          {windowTheme === "ember" && (
            <>
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("sky")})`} />
              <circle className="alcove-moon-halo" cx="182" cy="148" r="50" fill={`url(#${id("moonB")})`} />
              <circle cx="182" cy="148" r="18" fill={`url(#${id("moonD")})`} opacity="0.9" />
              <g className="alcove-rain alcove-rain--a" stroke={ALCOVE_COLORS.nightRain} strokeLinecap="round" strokeWidth="1.25">
                <line x1="138" y1="88" x2="126" y2="128" />
                <line x1="168" y1="112" x2="156" y2="154" />
                <line x1="204" y1="94" x2="192" y2="134" />
                <line x1="130" y1="178" x2="116" y2="222" />
                <line x1="176" y1="186" x2="163" y2="230" />
                <line x1="214" y1="172" x2="201" y2="216" />
              </g>
              <g className="alcove-rain alcove-rain--b" stroke={ALCOVE_COLORS.nightRain} strokeLinecap="round" strokeWidth="1.05">
                <line x1="150" y1="96" x2="139" y2="134" />
                <line x1="190" y1="124" x2="179" y2="164" />
                <line x1="146" y1="202" x2="134" y2="242" />
                <line x1="198" y1="204" x2="186" y2="244" />
                <line x1="122" y1="136" x2="112" y2="172" />
              </g>
              <rect x="108" y="256" width="120" height="100" fill={`url(#${id("mist")})`} />
              <path
                d="M 108 354 L 108 310 L 124 310 L 124 296 L 140 296 L 140 314 L 156 314 L 156 288 L 172 288 L 172 312 L 186 312 L 196 248 L 206 312 L 226 312 L 226 354 Z"
                fill={ALCOVE_COLORS.nightSilhouette}
                opacity="0.84"
              />
            </>
          )}

          {/* 2. OBSIDIAN — Sculpted Total Eclipse + Corona Rays + Faceted Obsidian Peaks */}
          {windowTheme === "obsidian" && (
            <>
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("obSky")})`} />
              {/* Starfield */}
              <g className="alcove-twinkle alcove-twinkle--a" fill={ALCOVE_COLORS.eclipseLight}>
                <circle cx="130" cy="112" r="1.4" />
                <circle cx="154" cy="98" r="1.0" />
                <circle cx="212" cy="108" r="1.45" />
                <circle cx="122" cy="172" r="1.15" />
                <circle cx="216" cy="186" r="1.05" />
              </g>
              <g className="alcove-twinkle alcove-twinkle--b" fill={ALCOVE_COLORS.dimStars}>
                <circle cx="144" cy="136" r="1.05" />
                <circle cx="164" cy="196" r="0.95" />
                <circle cx="198" cy="204" r="1.15" />
                <circle cx="128" cy="212" r="0.9" />
              </g>
              {/* Soft eclipse corona halo (unobstructed disc) */}
              <circle className="alcove-eclipse-pulse" cx="182" cy="148" r="58" fill={`url(#${id("obCorona")})`} />
              <circle cx="182" cy="148" r="22.8" stroke={ALCOVE_COLORS.eclipseRim} strokeOpacity="0.38" strokeWidth="3.4" />
              <circle cx="182" cy="148" r="20.2" stroke={ALCOVE_COLORS.eclipseLight} strokeWidth="2.0" opacity="0.96" />
              <circle cx="182" cy="148" r="18.6" fill={ALCOVE_COLORS.eclipseShadow} />
              {/* Backlit horizontal cloud wisps */}
              <path
                d="M 108 186 Q 146 174 182 182 T 226 176 L 226 196 L 108 196 Z"
                fill={ALCOVE_COLORS.distantRidge}
                opacity="0.48"
              />
              {/* Plane 1: Distant jagged peaks with eclipse-lit facets */}
              <path d="M 108 354 L 108 272 L 134 242 L 156 266 L 186 222 L 212 254 L 226 236 L 226 354 Z" fill={ALCOVE_COLORS.midRidge} />
              <path d="M 186 222 L 198 264 L 212 254 Z" fill={ALCOVE_COLORS.midRidgeLight} opacity="0.72" />
              <path d="M 134 242 L 146 274 L 156 266 Z" fill={ALCOVE_COLORS.midRidgeShade} opacity="0.65" />
              <path d="M 134 242 L 156 266 L 186 222 L 212 254 L 226 236" stroke={ALCOVE_COLORS.ridgeGleam} strokeOpacity="0.26" strokeWidth="1" />
              {/* Valley mist */}
              <rect x="108" y="252" width="120" height="102" fill={`url(#${id("obMist")})`} />
              {/* Plane 2: Mid peaks with warm rim reflection */}
              <path d="M 108 354 L 108 296 L 142 266 L 170 294 L 204 256 L 226 280 L 226 354 Z" fill={ALCOVE_COLORS.nearRidge} />
              <path d="M 204 256 L 214 298 L 226 280 Z" fill={ALCOVE_COLORS.nearRidgeLight} opacity="0.7" />
              <path d="M 142 266 L 154 298 L 170 294 Z" fill={ALCOVE_COLORS.nearRidgeShade} opacity="0.65" />
              <path d="M 142 266 L 170 294 L 204 256 L 226 280" stroke={ALCOVE_COLORS.eclipseRim} strokeOpacity="0.22" strokeWidth="0.95" />
              {/* Plane 3: Foreground obsidian crags */}
              <path d="M 108 354 L 108 318 L 136 298 L 164 318 L 196 290 L 226 312 L 226 354 Z" fill={ALCOVE_COLORS.eclipseShadow} />
              {/* On-click shooting star (high upper-left sky, clear of the eclipse disc) + diamond-ring flare */}
              <line
                className="alcove-shooting-star"
                x1="164"
                y1="92"
                x2="112"
                y2="138"
                stroke={ALCOVE_COLORS.meteor}
                strokeWidth="1.8"
                strokeLinecap="round"
              />
              <circle className="alcove-diamond-ring" cx="198" cy="136" r="20" fill={`url(#${id("obCorona")})`} />
            </>
          )}

          {/* 3. MIDNIGHT SLATE — Sculpted Harbor Gables, Clock Steeple, Sailboat & Lightning */}
          {windowTheme === "midnight" && (
            <>
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("msSky")})`} />
              {/* Layered storm clouds */}
              <path d="M 108 164 Q 134 148 164 158 T 226 150 L 226 184 L 108 184 Z" fill={ALCOVE_COLORS.harborHighCloud} opacity="0.58" />
              <path d="M 108 192 Q 142 180 184 190 T 226 184 L 226 208 L 108 208 Z" fill={ALCOVE_COLORS.harborLowCloud} opacity="0.46" />
              {/* Crescent moon */}
              <circle className="alcove-moon-halo" cx="186" cy="136" r="44" fill={`url(#${id("msMoonHalo")})`} />
              <path d="M 190 120 A 15 15 0 1 0 197 149 A 11.5 11.5 0 1 1 190 120 Z" fill={ALCOVE_COLORS.harborMoon} opacity="0.94" />
              {/* Distant clock-tower steeple & rooftops */}
              <path
                d="M 108 316 L 108 262 L 126 252 L 144 262 L 144 274 L 164 274 L 174 214 L 184 274 L 204 274 L 214 254 L 226 262 L 226 316 Z"
                fill={ALCOVE_COLORS.distantShore}
              />
              {/* Lit clock face in steeple */}
              <circle cx="174" cy="254" r="3.4" fill={ALCOVE_COLORS.lighthouseLamp} opacity="0.88" />
              {/* Foreground stepped gables & chimneys */}
              <path
                d="M 108 318 L 108 278 L 114 278 L 114 270 L 118 270 L 118 276 L 126 268 L 138 278 L 138 286 L 154 272 L 170 286 L 170 262 L 194 250 L 212 262 L 212 282 L 226 274 L 226 318 Z"
                fill={ALCOVE_COLORS.harborBuildings}
              />
              {/* Wet roof specular highlights (brighten during lightning click!) */}
              <path
                className="alcove-roof-glint"
                d="M 126 268 L 138 278 M 154 272 L 170 286 M 194 250 L 212 262"
                stroke={ALCOVE_COLORS.harborRainBlue}
                strokeOpacity="0.32"
                strokeWidth="1.2"
              />
              {/* Warm amber & cool slate lit windows + harbor quay streetlamps */}
              <g fill={ALCOVE_COLORS.harborWindows} opacity="0.9">
                <rect x="116" y="284" width="3.5" height="5" rx="0.5" />
                <rect x="124" y="284" width="3.5" height="5" rx="0.5" />
                <rect x="150" y="290" width="3.5" height="5" rx="0.5" />
                <rect x="158" y="290" width="3.5" height="5" rx="0.5" />
                <rect x="180" y="268" width="4" height="5.5" rx="0.5" />
                <rect x="190" y="268" width="4" height="5.5" rx="0.5" />
                <rect x="180" y="280" width="4" height="5.5" rx="0.5" />
                <rect x="190" y="294" width="4" height="5.5" rx="0.5" />
                <rect x="216" y="288" width="3.5" height="5" rx="0.5" />
                <circle cx="142" cy="312" r="2.1" />
                <circle cx="204" cy="312" r="2.1" />
              </g>
              <g fill={ALCOVE_COLORS.waterReflection} opacity="0.48">
                <rect x="124" y="296" width="3.5" height="5" rx="0.5" />
                <rect x="190" y="280" width="4" height="5.5" rx="0.5" />
                <rect x="158" y="302" width="3.5" height="5" rx="0.5" />
              </g>
              {/* Harbor water, moored boat silhouette & animated reflections */}
              <rect x="108" y="316" width="120" height="38" fill={`url(#${id("msWater")})`} />
              <line x1="108" y1="316" x2="226" y2="316" stroke={ALCOVE_COLORS.harborMoonHalo2} strokeOpacity="0.28" strokeWidth="1" />
              <path d="M 122 332 L 148 332 L 144 338 L 126 338 Z M 135 332 L 135 304" fill={ALCOVE_COLORS.boatHull} stroke={ALCOVE_COLORS.boatOutline} strokeWidth="1.1" />
              <g className="alcove-harbor-glint" stroke={ALCOVE_COLORS.harborWindows} strokeLinecap="round" strokeWidth="1.4">
                <line x1="118" y1="324" x2="130" y2="324" />
                <line x1="178" y1="326" x2="196" y2="326" />
                <line x1="150" y1="334" x2="164" y2="334" />
                <line x1="182" y1="340" x2="194" y2="340" />
                <line x1="202" y1="324" x2="214" y2="324" />
              </g>
              {/* Two-layer diagonal rain streaks */}
              <g className="alcove-rain alcove-rain--a" stroke={ALCOVE_COLORS.harborRainPale} strokeLinecap="round" strokeWidth="1.2">
                <line x1="138" y1="88" x2="124" y2="134" />
                <line x1="172" y1="106" x2="158" y2="152" />
                <line x1="208" y1="92" x2="194" y2="138" />
                <line x1="130" y1="184" x2="116" y2="230" />
                <line x1="182" y1="190" x2="168" y2="236" />
                <line x1="216" y1="170" x2="202" y2="216" />
              </g>
              <g className="alcove-rain alcove-rain--b" stroke={ALCOVE_COLORS.harborRainBlue} strokeLinecap="round" strokeWidth="1.0">
                <line x1="154" y1="98" x2="142" y2="140" />
                <line x1="194" y1="126" x2="182" y2="168" />
                <line x1="146" y1="212" x2="134" y2="254" />
                <line x1="198" y1="218" x2="186" y2="260" />
              </g>
              {/* On-click forked lightning bolt + sheet flash */}
              <path
                className="alcove-lightning-bolt"
                d="M 164 88 L 154 134 L 166 142 L 150 198 L 158 202 L 146 244"
                stroke={ALCOVE_COLORS.lightning}
                strokeWidth="2.1"
                strokeLinecap="round"
                strokeLinejoin="round"
              />
              <rect className="alcove-lightning-flash" x="108" y="84" width="120" height="272" fill={ALCOVE_COLORS.lightningFlash} />
            </>
          )}

          {/* 4. BOTANICAL STUDY — Victorian Conservatory, Moonbeams, Layered Vines & Fireflies */}
          {windowTheme === "botanical" && (
            <>
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("bsSky")})`} />
              {/* Diagonal shafts of moonlight slicing through mist */}
              <polygon className="alcove-moonbeam" points="196,84 226,84 156,354 108,354" fill={`url(#${id("bsBeam")})`} />
              <polygon className="alcove-moonbeam" points="148,84 174,84 118,286 108,244" fill={`url(#${id("bsBeam")})`} opacity="0.65" />
              {/* Distant forest canopy silhouettes */}
              <path
                d="M 108 354 L 108 260 C 122 244 142 248 156 266 C 172 234 198 228 226 250 L 226 354 Z"
                fill={ALCOVE_COLORS.botanicalHills}
              />
              <rect x="108" y="252" width="120" height="102" fill={`url(#${id("bsMist")})`} />
              {/* Victorian wrought-brass conservatory mullions + gothic arch fan tracery */}
              <g stroke={ALCOVE_COLORS.ruinsOutline} strokeOpacity="0.34" strokeWidth="1.35">
                <line x1="168" y1="88" x2="168" y2="354" />
                <line x1="110" y1="204" x2="226" y2="204" />
                <line x1="110" y1="280" x2="226" y2="280" />
                <path d="M 110 176 C 138 144 190 144 226 176" />
                <path d="M 134 132 C 154 124 184 124 204 134" strokeOpacity="0.22" />
              </g>
              <g fill={ALCOVE_COLORS.ruinsGleam} opacity="0.52">
                <circle cx="168" cy="204" r="2.2" />
                <circle cx="168" cy="280" r="2.2" />
              </g>
              {/* Hanging ivy vines with veined leaves */}
              <g className="alcove-vine-sway">
                <path
                  d="M 146 88 C 138 122 154 156 144 198 M 196 88 C 204 124 188 160 198 210 M 124 148 C 120 178 130 202 122 228"
                  stroke={ALCOVE_COLORS.branchShadow}
                  strokeWidth="2.1"
                  strokeLinecap="round"
                />
                <g fill={ALCOVE_COLORS.branchLeaf} stroke={ALCOVE_COLORS.branchLeafOutline} strokeOpacity="0.4" strokeWidth="0.6">
                  <ellipse cx="139" cy="116" rx="8.5" ry="4" transform="rotate(-28 139 116)" />
                  <ellipse cx="154" cy="134" rx="8.5" ry="4" transform="rotate(24 154 134)" />
                  <ellipse cx="141" cy="158" rx="7.5" ry="3.8" transform="rotate(-22 141 158)" />
                  <ellipse cx="152" cy="182" rx="7" ry="3.5" transform="rotate(26 152 182)" />
                  <ellipse cx="190" cy="122" rx="8.5" ry="4" transform="rotate(28 190 122)" />
                  <ellipse cx="206" cy="146" rx="8.5" ry="4" transform="rotate(-20 206 146)" />
                  <ellipse cx="192" cy="174" rx="7.5" ry="3.8" transform="rotate(24 192 174)" />
                  <ellipse cx="204" cy="198" rx="6.8" ry="3.4" transform="rotate(-24 204 198)" />
                </g>
              </g>
              {/* Foreground conservatory foliage */}
              <path
                d="M 108 354 C 124 316 144 304 162 324 C 180 296 204 294 226 318 L 226 354 Z"
                fill={ALCOVE_COLORS.woodlandSilhouette}
              />
              {/* Drifting golden fireflies */}
              <g className="alcove-firefly alcove-firefly--a">
                <circle cx="142" cy="242" r="10" fill={`url(#${id("bsFly")})`} />
                <circle cx="142" cy="242" r="2.1" fill={ALCOVE_COLORS.fireflyCore} />
              </g>
              <g className="alcove-firefly alcove-firefly--b">
                <circle cx="192" cy="186" r="11" fill={`url(#${id("bsFly")})`} />
                <circle cx="192" cy="186" r="2.2" fill={ALCOVE_COLORS.fireflyCore} />
              </g>
              <g className="alcove-firefly alcove-firefly--c">
                <circle cx="176" cy="286" r="9" fill={`url(#${id("bsFly")})`} />
                <circle cx="176" cy="286" r="1.9" fill={ALCOVE_COLORS.fireflyCore} />
              </g>
              {/* On-click rising firefly scatter */}
              <g className="alcove-firefly-burst">
                <circle cx="132" cy="272" r="2.2" fill={ALCOVE_COLORS.fireflyPale} />
                <circle cx="154" cy="252" r="2.6" fill={ALCOVE_COLORS.fireflyGold} />
                <circle cx="174" cy="268" r="2.0" fill={ALCOVE_COLORS.fireflyPale} />
                <circle cx="196" cy="246" r="2.5" fill={ALCOVE_COLORS.fireflyGold} />
                <circle cx="212" cy="278" r="2.1" fill={ALCOVE_COLORS.fireflyPale} />
                <circle cx="164" cy="232" r="2.3" fill={ALCOVE_COLORS.fireflyPale} />
              </g>
            </>
          )}

          {/* Subtle diagonal glass reflection + recessed arch vignette */}
          <polygon points="108,84 186,84 108,236" fill={`url(#${id("glassGlint")})`} pointerEvents="none" />
          <path
            d="M 110 354 L 110 208 C 110 134 158 88 226 88"
            stroke={ALCOVE_COLORS.propShadow}
            strokeWidth="14"
            opacity="0.56"
            filter={`url(#${id("bsoft")})`}
          />
        </g>

        {/* ========== SCULPTED LEDGE PROPS (built to react physically with their animations) ========== */}

        {/* 1. OBSIDIAN — Sculpted Fluted Basalt Pillar Candle (click → physical molten wax drip down side + pooling) */}
        {propTheme === "obsidian" && (
          <g className="alcove-incense-hit alcove-prop--candle" onClick={triggerProp}>
            <rect x="14" y="196" width="68" height="158" fill="transparent" />
            <ellipse cx="48" cy="352" rx="31" ry="5" fill={ALCOVE_COLORS.black} opacity="0.82" filter={`url(#${id("b2")})`} />
            {/* Stepped hammered-iron dish */}
            <path d="M 18 338 L 78 338 L 71 350 C 60 353 36 353 25 350 Z" fill={`url(#${id("obDish")})`} />
            <ellipse cx="48" cy="338" rx="30" ry="4.5" fill={ALCOVE_COLORS.candleBase} stroke={ALCOVE_COLORS.candleBaseRim} strokeOpacity="0.55" strokeWidth="1.1" />
            <ellipse cx="48" cy="338" rx="22" ry="3" fill={ALCOVE_COLORS.candleBaseWell} />
            {/* Expanding melted wax pool at base on click */}
            <ellipse className="alcove-wax-puddle" cx="38" cy="338" rx="8" ry="2.2" fill={ALCOVE_COLORS.waxPuddle} />
            {/* Fluted basalt wax body */}
            <path
              d="M 31 256 C 31 253 65 253 65 256 L 65 337 C 56 340 40 340 31 337 Z"
              fill={`url(#${id("obWax")})`}
              stroke={ALCOVE_COLORS.candleOutline}
              strokeWidth="0.9"
            />
            <path
              d="M 31 256 C 31 253 65 253 65 256 L 65 288 L 31 288 Z"
              fill={`url(#${id("obWaxGlow")})`}
              opacity="0.55"
            />
            {/* Carved vertical flutes */}
            <line x1="38" y1="262" x2="38" y2="335" stroke={ALCOVE_COLORS.paperWhite} strokeOpacity="0.10" strokeWidth="1.1" />
            <line x1="48" y1="264" x2="48" y2="336" stroke={ALCOVE_COLORS.paperWhite} strokeOpacity="0.07" strokeWidth="1.1" />
            <line x1="58" y1="262" x2="58" y2="335" stroke={ALCOVE_COLORS.black} strokeOpacity="0.5" strokeWidth="1.2" />
            {/* Melted wax crater rim & existing static drips */}
            <ellipse cx="48" cy="256" rx="17" ry="4.2" fill={ALCOVE_COLORS.candleTop} stroke={ALCOVE_COLORS.candleTopRim} strokeOpacity="0.48" strokeWidth="0.9" />
            <ellipse cx="48" cy="256.5" rx="11" ry="2.4" fill={ALCOVE_COLORS.wickWell} opacity="0.85" />
            <path
              d="M 34 258 C 34 270 36 278 35 286 C 34 289 37 289 37 285 C 37 276 39 268 39 259 Z"
              fill={ALCOVE_COLORS.waxDrip}
              opacity="0.92"
            />
            <path
              d="M 55 259 C 55 267 57 273 56 277 C 56 279 59 279 59 275 C 59 268 60 264 60 258 Z"
              fill={ALCOVE_COLORS.waxDripShade}
              opacity="0.9"
            />
            {/* Animated melting wax trail + rolling droplet on click */}
            <rect className="alcove-wax-trail" x="38.5" y="258" width="3.2" height="78" rx="1.6" fill={ALCOVE_COLORS.waxTrail} />
            <path
              className="alcove-wax-drop"
              d="M 40.1 255 C 42.4 258.5 42.6 262 40.1 263.5 C 37.6 262 37.8 258.5 40.1 255 Z"
              fill={ALCOVE_COLORS.waxLip}
              stroke={ALCOVE_COLORS.waxLipRim}
              strokeOpacity="0.5"
              strokeWidth="0.6"
            />
            {/* Curled charred wick */}
            <path d="M 48 256 Q 47 250 49 245" stroke={ALCOVE_COLORS.wick} strokeWidth="1.7" strokeLinecap="round" />
            {/* Quiet flame (dips & recovers on click instead of generic glow blast) */}
            <g className="alcove-candle-flame">
              <path d="M 48 216 C 55 228 56 239 48 248 C 40 239 41 228 48 216 Z" fill={ALCOVE_COLORS.flameOrange} />
              <path d="M 48 224 C 52.5 231 52.5 239 48 245 C 43.5 239 43.5 231 48 224 Z" fill={ALCOVE_COLORS.flameInner} />
              <ellipse cx="48" cy="242" rx="2.4" ry="3" fill={ALCOVE_COLORS.flameBlue} opacity="0.62" />
              <ellipse cx="48" cy="237" rx="2.0" ry="4.2" fill={ALCOVE_COLORS.warmWhite} />
            </g>
          </g>
        )}

        {/* 2. MIDNIGHT SLATE — Turned-Steel & Blown-Glass Hourglass (click → 180° physical flip + sand reset, zero glow) */}
        {propTheme === "midnight" && (
          <g className="alcove-incense-hit alcove-prop--hourglass" onClick={triggerProp}>
            <rect x="14" y="230" width="70" height="124" fill="transparent" />
            <ellipse className="alcove-hg-shadow" cx="49" cy="352" rx="30" ry="4.8" fill={ALCOVE_COLORS.hourglassShadow} opacity="0.82" filter={`url(#${id("b2")})`} />
            <g className="alcove-hg-body">
              <path d="M 20 344 L 78 344 L 75 351 L 23 351 Z" fill={`url(#${id("msMetal")})`} />
              <rect x="23" y="339" width="52" height="5.5" rx="2" fill={`url(#${id("msMetal")})`} stroke={ALCOVE_COLORS.hourglassCapRim} strokeOpacity="0.28" strokeWidth="0.8" />
              <rect x="23" y="247" width="52" height="5.5" rx="2" fill={`url(#${id("msMetal")})`} stroke={ALCOVE_COLORS.hourglassCapRim} strokeOpacity="0.28" strokeWidth="0.8" />
              <path d="M 20 242 L 78 242 L 75 247 L 23 247 Z" fill={`url(#${id("msMetal")})`} />
              <line x1="27" y1="252" x2="27" y2="339" stroke={`url(#${id("msMetal")})`} strokeWidth="2.8" />
              <line x1="71" y1="252" x2="71" y2="339" stroke={`url(#${id("msMetal")})`} strokeWidth="2.8" />
              <rect x="24.5" y="293" width="5" height="4" rx="1.5" fill={`url(#${id("msMetal")})`} />
              <rect x="68.5" y="293" width="5" height="4" rx="1.5" fill={`url(#${id("msMetal")})`} />
              <path
                d="M 32 252 C 32 276 45.5 287 46 295 C 45.5 303 32 314 32 339 L 66 339 C 66 314 52.5 303 52 295 C 52.5 287 66 276 66 252 Z"
                fill={`url(#${id("msGlass")})`}
                stroke={ALCOVE_COLORS.hourglassGlassRim}
                strokeOpacity="0.52"
                strokeWidth="1.2"
              />
              <path d="M 36.5 272 Q 49 276 61.5 272 C 58 282 52 288 49 294 C 46 288 40 282 36.5 272 Z" fill={`url(#${id("msSand")})`} />
              <ellipse cx="49" cy="272" rx="12.5" ry="2.2" fill={ALCOVE_COLORS.sandSurface} opacity="0.82" />
              <line className="alcove-sand-stream" x1="49" y1="295" x2="49" y2="332" stroke={ALCOVE_COLORS.sandStream} strokeWidth="1.6" strokeDasharray="2 3" />
              <path d="M 34 338 C 39 322 45 316 49 316 C 53 316 59 322 64 338 Z" fill={`url(#${id("msSand")})`} />
              <path d="M 36 258 C 36 270 40 278 43 283" stroke={ALCOVE_COLORS.paperWhite} strokeOpacity="0.38" strokeWidth="1.5" strokeLinecap="round" />
              <path d="M 36 332 C 36 320 40 312 43 307" stroke={ALCOVE_COLORS.paperWhite} strokeOpacity="0.28" strokeWidth="1.3" strokeLinecap="round" />
            </g>
          </g>
        )}

        {/* 3. BOTANICAL STUDY — Sculpted Terracotta Fern (click → fronds shake & shed 3 green leaves onto the shelf) */}
        {propTheme === "botanical" && (
          <g className="alcove-incense-hit alcove-prop--fern" onClick={triggerProp}>
            <rect x="12" y="226" width="76" height="128" fill="transparent" />
            <ellipse cx="50" cy="352" rx="25" ry="4.6" fill={ALCOVE_COLORS.plantShadow} opacity="0.82" filter={`url(#${id("b2")})`} />

            {/* Layered feathery fern fronds in 3 greens */}
            <g className="alcove-fern-fronds">
              <g fill={ALCOVE_COLORS.plantLeavesDark}>
                <path d="M 50 304 C 42 280 34 258 30 242 C 38 254 46 274 52 304 Z" />
                <path d="M 50 304 C 58 278 66 256 72 242 C 64 256 56 276 50 304 Z" />
              </g>
              <path d="M 50 306 C 40 286 30 274 20 268" stroke={ALCOVE_COLORS.plantStemLeft} strokeWidth="1.5" strokeLinecap="round" />
              <g fill={ALCOVE_COLORS.plantLeavesLeft}>
                <ellipse cx="26" cy="272" rx="5.5" ry="2.2" transform="rotate(-24 26 272)" />
                <ellipse cx="32" cy="278" rx="6.5" ry="2.5" transform="rotate(-38 32 278)" />
                <ellipse cx="38" cy="286" rx="7" ry="2.6" transform="rotate(-48 38 286)" />
                <ellipse cx="34" cy="271" rx="6" ry="2.3" transform="rotate(14 34 271)" />
                <ellipse cx="41" cy="280" rx="6.5" ry="2.5" transform="rotate(8 41 280)" />
              </g>
              <path d="M 50 306 C 49 282 48 260 51 240" stroke={ALCOVE_COLORS.plantStemCenter} strokeWidth="1.5" strokeLinecap="round" />
              <g fill={ALCOVE_COLORS.plantLeavesCenter}>
                <ellipse cx="45" cy="254" rx="6.2" ry="2.3" transform="rotate(-22 45 254)" />
                <ellipse cx="55" cy="252" rx="6.2" ry="2.3" transform="rotate(20 55 252)" />
                <ellipse cx="44" cy="266" rx="7" ry="2.6" transform="rotate(-20 44 266)" />
                <ellipse cx="56" cy="265" rx="7" ry="2.6" transform="rotate(20 56 265)" />
                <ellipse cx="44" cy="279" rx="7.2" ry="2.7" transform="rotate(-16 44 279)" />
                <ellipse cx="56" cy="278" rx="7.2" ry="2.7" transform="rotate(16 56 278)" />
                <ellipse cx="50" cy="242" rx="4.5" ry="2" transform="rotate(-82 50 242)" />
              </g>
              <path d="M 51 306 C 60 286 70 274 80 268" stroke={ALCOVE_COLORS.plantStemRight} strokeWidth="1.5" strokeLinecap="round" />
              <g fill={ALCOVE_COLORS.plantLeavesRight}>
                <ellipse cx="74" cy="272" rx="5.5" ry="2.2" transform="rotate(24 74 272)" />
                <ellipse cx="68" cy="278" rx="6.5" ry="2.5" transform="rotate(38 68 278)" />
                <ellipse cx="62" cy="286" rx="7" ry="2.6" transform="rotate(48 62 286)" />
                <ellipse cx="66" cy="271" rx="6" ry="2.3" transform="rotate(-14 66 271)" />
              </g>
            </g>

            {/* Aged terracotta pot with rolled rim & dark soil */}
            <ellipse cx="50" cy="303" rx="20" ry="4" fill={ALCOVE_COLORS.plantSoil} />
            <path d="M 31 306 L 69 306 L 64 348 C 57 351 43 351 36 348 Z" fill={`url(#${id("bsPot")})`} />
            <path d="M 32 314 Q 50 318 68 314" stroke={ALCOVE_COLORS.plantPotSeam} strokeOpacity="0.4" strokeWidth="1.2" />
            <rect x="28" y="299" width="44" height="9" rx="3" fill={`url(#${id("bsPot")})`} stroke={ALCOVE_COLORS.plantPotRim} strokeOpacity="0.4" strokeWidth="0.9" />

            {/* Detached fern leaflets that flutter down and land on the shelf on click */}
            <ellipse className="alcove-leaf-fall alcove-leaf-fall--a" cx="32" cy="278" rx="5.5" ry="2.3" fill={ALCOVE_COLORS.plantLeavesCenter} />
            <ellipse className="alcove-leaf-fall alcove-leaf-fall--b" cx="68" cy="276" rx="5.2" ry="2.2" fill={ALCOVE_COLORS.plantLeavesLeft} />
            <ellipse className="alcove-leaf-fall alcove-leaf-fall--c" cx="56" cy="264" rx="4.8" ry="2.0" fill={ALCOVE_COLORS.plantStemCenter} />
          </g>
        )}

        {/* 4. DEFAULT — Stoneware Incense Censer */}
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
              <ellipse cx="54" cy="353" rx="28" ry="4.5" fill={ALCOVE_COLORS.propShadow} opacity="0.72" filter={`url(#${id("b2")})`} />
              <path d="M 31 323 C 31 342 38 352 54 352 C 70 352 77 342 77 323 Z" fill={`url(#${id("pot")})`} />
              <path d="M 32.5 330 Q 54 336 75.5 330" stroke={ALCOVE_COLORS.incensePotTrim} strokeWidth="1.3" opacity="0.58" fill="none" />
              <ellipse cx="54" cy="323" rx="23" ry="5.5" fill={ALCOVE_COLORS.incensePotTop} stroke={ALCOVE_COLORS.incensePotTrim} strokeWidth="1.2" strokeOpacity="0.65" />
              <ellipse cx="54" cy="323.5" rx="15" ry="3.2" fill={ALCOVE_COLORS.incenseAsh} opacity="0.82" />
              <path d="M 50.5 323 L 56 323 L 40.5 190 L 35.5 190 Z" fill={`url(#${id("stick")})`} />
              <circle className="alcove-ember-halo" cx="38" cy="189" r="20" fill={`url(#${id("ember")})`} />
              <ellipse className="alcove-ember-core" cx="38" cy="189" rx="3.4" ry="4.8" transform="rotate(-6 38 189)" fill={ALCOVE_COLORS.flameOrange} />
              <circle className="alcove-ember-core" cx="38" cy="187.5" r="1.8" fill={ALCOVE_COLORS.incenseSpark} />
            </g>
          </>
        )}
      </svg>
    </div>
  );
}

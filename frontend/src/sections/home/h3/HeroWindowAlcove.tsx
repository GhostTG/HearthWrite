import { useCallback, useEffect, useId, useRef, useState } from "react";
import { HeroAlcoveWebGL } from "./HeroAlcoveWebGL";

type RoomThemeKey = "ember" | "obsidian" | "alabaster" | "midnight" | "botanical";

function parseThemeKey(val: string | null): RoomThemeKey | null {
  if (!val) return null;
  const low = val.toLowerCase();
  if (low === "ember" || low === "obsidian" || low === "alabaster" || low === "midnight" || low === "botanical") {
    return low;
  }
  return null;
}

function resolveThemeState(): {
  windowTheme: RoomThemeKey;
  propTheme: RoomThemeKey;
  isLight: boolean;
} {
  if (typeof document === "undefined") {
    return { windowTheme: "ember", propTheme: "ember", isLight: false };
  }
  const h = document.documentElement;
  const base: RoomThemeKey = parseThemeKey(h.getAttribute("data-hw-theme")) || "ember";
  const winAttr = h.getAttribute("data-hw-theme-window");
  const propAttr = h.getAttribute("data-hw-theme-prop");
  const windowTheme: RoomThemeKey =
    winAttr === "0" ? "ember" : parseThemeKey(winAttr) || base;
  const propTheme: RoomThemeKey =
    propAttr === "0" ? "ember" : parseThemeKey(propAttr) || base;
  const isLight =
    h.getAttribute("data-hw-scheme") === "light" ||
    h.getAttribute("data-theme") === "light" ||
    h.getAttribute("data-hw-palette") === "light";
  return { windowTheme, propTheme, isLight };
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
  const [glActive, setGlActive] = useState(false);
  const [propActive, setPropActive] = useState(false);
  const [winActive, setWinActive] = useState(false);
  const [jarActive, setJarActive] = useState(false);
  const propTimer = useRef<number | null>(null);
  const winTimer = useRef<number | null>(null);
  const jarTimer = useRef<number | null>(null);
  const handleGlStatus = useCallback((active: boolean) => setGlActive(active), []);

  useEffect(() => {
    const obs = new MutationObserver(() => setState(resolveThemeState()));
    obs.observe(document.documentElement, {
      attributes: true,
      attributeFilter: [
        "data-hw-theme",
        "data-hw-theme-window",
        "data-hw-theme-prop",
        "data-hw-scheme",
        "data-theme",
        "data-hw-palette",
      ],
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

  const triggerJar = () => {
    setJarActive(false);
    if (jarTimer.current !== null) window.clearTimeout(jarTimer.current);
    requestAnimationFrame(() => {
      setJarActive(true);
      jarTimer.current = window.setTimeout(() => {
        setJarActive(false);
        jarTimer.current = null;
      }, 2200);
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

  const { windowTheme, propTheme, isLight } = state;
  const showGlGlass = windowTheme === "ember";
  const showGlAtmo = propTheme === "ember";
  const useC9Bay = showGlGlass && glActive;
  const useGlAtmo = showGlAtmo && glActive;
  const c9 = isLight
    ? {
        archOut0: "#d6b898",
        archOut1: "#c39f7b",
        archOut2: "#ab8662",
        archOut3: "#8e6b4a",
        archIn0: "#c8a684",
        archIn1: "#b4906c",
        archIn2: "#957150",
        jambL0: "#c6a27e",
        jambL1: "#d5ae86",
        jambL2: "#9f7a58",
        jambL3: "#73543a",
        jambA0: "#cda882",
        jambA1: "#a6825f",
        jambA2: "#7d7774",
        jambA3: "#8ea0b8",
        mulV0: "#d7b999",
        mulV1: "#bf9b77",
        mulV2: "#9d7957",
        mulV3: "#78583c",
        mulH0: "#d7b999",
        mulH1: "#bf9b77",
        mulH2: "#9c7856",
        mulH3: "#75553a",
        mulSpec: "#f3e1cc",
        mulJoint: "#b4906c",
        bay0: "#c5a788",
        bay1: "#cfB396",
        bay2: "#d8bfa5",
        bay3: "#dfc8b0",
        glassEdge: "#6e523a",
        archShadow: "#7a5b40",
        archShadowOp: "0.26",
        bevelStroke: "#e8d2ba",
        censerShadow: "#5c422c",
        censerShadowOp: "0.34",
        censerCoreOp: "0.42",
      }
    : {
        archOut0: "#4b3526",
        archOut1: "#39271c",
        archOut2: "#2b1d14",
        archOut3: "#1d130d",
        archIn0: "#3d2a1e",
        archIn1: "#2b1d14",
        archIn2: "#1d130d",
        jambL0: "#4a3120",
        jambL1: "#583a26",
        jambL2: "#2b1d14",
        jambL3: "#18100b",
        jambA0: "#523724",
        jambA1: "#312117",
        jambA2: "#262c3a",
        jambA3: "#4e6484",
        mulV0: "#4e3626",
        mulV1: "#39271c",
        mulV2: "#251811",
        mulV3: "#170f0a",
        mulH0: "#4e3626",
        mulH1: "#39271c",
        mulH2: "#241710",
        mulH3: "#160e09",
        mulSpec: "#6c4d38",
        mulJoint: "#322117",
        bay0: "#18100b",
        bay1: "#1d130d",
        bay2: "#251811",
        bay3: "#2b1d14",
        glassEdge: "#160f0b",
        archShadow: "#040201",
        archShadowOp: "0.62",
        bevelStroke: "#5d4230",
        censerShadow: "#040201",
        censerShadowOp: "0.78",
        censerCoreOp: "0.94",
      };

  return (
    <div
      className={`alcove-scene${propActive ? " is-flaring" : ""}${winActive ? " is-win-burst" : ""}${jarActive ? " is-jar" : ""}`}
      data-hw-alcove-scene={windowTheme}
      data-hw-alcove-prop={propTheme}
    >
      <HeroAlcoveWebGL
        showGlass={showGlGlass}
        showAtmo={showGlAtmo}
        flaring={propActive}
        isLight={isLight}
        onStatusChange={handleGlStatus}
      />
      <svg
        className="alcove-scene-svg"
        viewBox="0 0 226 354"
        width="226"
        height="354"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
      >
        <defs>
          {/* Default Rainy Night — 5-plane atmospheric upgrade */}
          <linearGradient id={id("sky")} x1="0.15" y1="0" x2="0.85" y2="1">
            <stop offset="0%" stopColor="#080e18" />
            <stop offset="48%" stopColor="#121e30" />
            <stop offset="84%" stopColor="#1c2a3e" />
            <stop offset="100%" stopColor="#282630" />
          </linearGradient>
          <radialGradient id={id("moonB")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor="#fff4de" stopOpacity="0.44" />
            <stop offset="32%" stopColor="#d4e2f7" stopOpacity="0.18" />
            <stop offset="68%" stopColor="#7c98c2" stopOpacity="0.06" />
            <stop offset="100%" stopColor="#131f31" stopOpacity="0" />
          </radialGradient>
          <radialGradient id={id("moonD")} cx="38%" cy="35%" r="65%">
            <stop offset="0%" stopColor="#fffaf0" />
            <stop offset="72%" stopColor="#f5ead6" />
            <stop offset="100%" stopColor="#d6c4a6" />
          </radialGradient>
          <linearGradient id={id("mist")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor="#241f26" stopOpacity="0.56" />
            <stop offset="48%" stopColor="#7f99bd" stopOpacity="0.16" />
            <stop offset="100%" stopColor="#192332" stopOpacity="0" />
          </linearGradient>
          <radialGradient id={id("glassFrost")} cx="50%" cy="50%" r="60%">
            <stop offset="62%" stopColor="#080c14" stopOpacity="0" />
            <stop offset="100%" stopColor="#070a10" stopOpacity="0.48" />
          </radialGradient>

          {/* Obsidian Eclipse & Sculpted Basalt Pillar Candle */}
          <linearGradient id={id("obSky")} x1="0.1" y1="0" x2="0.2" y2="1">
            <stop offset="0%" stopColor="#030307" />
            <stop offset="48%" stopColor="#0c0d17" />
            <stop offset="82%" stopColor="#191b2a" />
            <stop offset="100%" stopColor="#261d26" />
          </linearGradient>
          <radialGradient id={id("obCorona")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor="#fff8ea" stopOpacity="0.76" />
            <stop offset="28%" stopColor="#eba074" stopOpacity="0.34" />
            <stop offset="60%" stopColor="#946c7a" stopOpacity="0.11" />
            <stop offset="100%" stopColor="#000000" stopOpacity="0" />
          </radialGradient>
          <linearGradient id={id("obMist")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor="#32232c" stopOpacity="0.76" />
            <stop offset="52%" stopColor="#26293a" stopOpacity="0.34" />
            <stop offset="100%" stopColor="#26293a" stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("obWax")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor="#0e0e14" />
            <stop offset="26%" stopColor="#343442" />
            <stop offset="54%" stopColor="#242430" />
            <stop offset="82%" stopColor="#16161e" />
            <stop offset="100%" stopColor="#09090d" />
          </linearGradient>
          <radialGradient id={id("obWaxGlow")} cx="50%" cy="0%" r="90%">
            <stop offset="0%" stopColor="#ffae66" stopOpacity="0.68" />
            <stop offset="44%" stopColor="#c4603c" stopOpacity="0.26" />
            <stop offset="100%" stopColor="#b85c3a" stopOpacity="0" />
          </radialGradient>
          <linearGradient id={id("obDish")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor="#111117" />
            <stop offset="34%" stopColor="#464654" />
            <stop offset="68%" stopColor="#262630" />
            <stop offset="100%" stopColor="#0c0c11" />
          </linearGradient>
          <linearGradient id={id("obCopper")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor="#4f2514" />
            <stop offset="34%" stopColor="#f0ad86" />
            <stop offset="68%" stopColor="#b85c3a" />
            <stop offset="100%" stopColor="#3c1a0e" />
          </linearGradient>

          {/* Alabaster (True White) Sunlit Alpine Sky & Glazed Porcelain Tea Vessel */}
          <linearGradient id={id("alSky")} x1="0.1" y1="0" x2="0.2" y2="1">
            <stop offset="0%" stopColor="#c6ddf5" />
            <stop offset="48%" stopColor="#e5f0fb" />
            <stop offset="86%" stopColor="#f8f4ee" />
            <stop offset="100%" stopColor="#ffffff" />
          </linearGradient>
          <radialGradient id={id("alSun")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor="#ffffff" stopOpacity="0.96" />
            <stop offset="38%" stopColor="#f8e3c8" stopOpacity="0.48" />
            <stop offset="100%" stopColor="#ffffff" stopOpacity="0" />
          </radialGradient>
          <linearGradient id={id("alBeam")} x1="0.8" y1="0" x2="0.1" y2="1">
            <stop offset="0%" stopColor="#fffdf8" stopOpacity="0.44" />
            <stop offset="60%" stopColor="#fff7eb" stopOpacity="0.14" />
            <stop offset="100%" stopColor="#ffffff" stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("alMist")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor="#ffffff" stopOpacity="0.72" />
            <stop offset="60%" stopColor="#f2f5f9" stopOpacity="0.22" />
            <stop offset="100%" stopColor="#ffffff" stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("alPorc")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor="#d8d6d2" />
            <stop offset="28%" stopColor="#ffffff" />
            <stop offset="64%" stopColor="#f2f0ec" />
            <stop offset="100%" stopColor="#c9c6c0" />
          </linearGradient>
          <linearGradient id={id("alBrass")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor="#8c6432" />
            <stop offset="36%" stopColor="#f6dfaa" />
            <stop offset="72%" stopColor="#c49452" />
            <stop offset="100%" stopColor="#6e4b20" />
          </linearGradient>

          {/* Midnight Slate Harbor & Sculpted Brass-Steel Hourglass */}
          <linearGradient id={id("msSky")} x1="0.1" y1="0" x2="0.2" y2="1">
            <stop offset="0%" stopColor="#040912" />
            <stop offset="46%" stopColor="#0f1d33" />
            <stop offset="82%" stopColor="#1d3252" />
            <stop offset="100%" stopColor="#273e61" />
          </linearGradient>
          <radialGradient id={id("msMoonHalo")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor="#edf5ff" stopOpacity="0.46" />
            <stop offset="42%" stopColor="#8bb6f2" stopOpacity="0.16" />
            <stop offset="76%" stopColor="#5884c4" stopOpacity="0.05" />
            <stop offset="100%" stopColor="#7da8e8" stopOpacity="0" />
          </radialGradient>
          <radialGradient id={id("msMoonDisc")} cx="36%" cy="34%" r="68%">
            <stop offset="0%" stopColor="#ffffff" />
            <stop offset="68%" stopColor="#dceaff" />
            <stop offset="100%" stopColor="#a6c2e8" />
          </radialGradient>
          <linearGradient id={id("msHarborMist")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor="#243a5e" stopOpacity="0.54" />
            <stop offset="55%" stopColor="#4d73ab" stopOpacity="0.14" />
            <stop offset="100%" stopColor="#162844" stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("msWater")} x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stopColor="#101f38" />
            <stop offset="55%" stopColor="#091324" />
            <stop offset="100%" stopColor="#040912" />
          </linearGradient>
          <linearGradient id={id("msMetal")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor="#243144" />
            <stop offset="26%" stopColor="#8ba5c9" />
            <stop offset="48%" stopColor="#d2e2f7" />
            <stop offset="74%" stopColor="#536b8c" />
            <stop offset="100%" stopColor="#1c2636" />
          </linearGradient>
          <linearGradient id={id("msGlass")} x1="0" y1="0" x2="1" y2="0.6">
            <stop offset="0%" stopColor="#e8f2ff" stopOpacity="0.38" />
            <stop offset="32%" stopColor="#a4c6f5" stopOpacity="0.12" />
            <stop offset="74%" stopColor="#6a8ec4" stopOpacity="0.06" />
            <stop offset="100%" stopColor="#dcebff" stopOpacity="0.26" />
          </linearGradient>
          <linearGradient id={id("msSand")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor="#a87c3e" />
            <stop offset="40%" stopColor="#fae0aa" />
            <stop offset="78%" stopColor="#cfa05d" />
            <stop offset="100%" stopColor="#825b26" />
          </linearGradient>

          {/* Botanical Conservatory & Terracotta Fern + Brass Lantern */}
          <linearGradient id={id("bsSky")} x1="0.1" y1="0" x2="0.2" y2="1">
            <stop offset="0%" stopColor="#040f0a" />
            <stop offset="46%" stopColor="#0e261c" />
            <stop offset="82%" stopColor="#1a3e2f" />
            <stop offset="100%" stopColor="#244f3d" />
          </linearGradient>
          <linearGradient id={id("bsBeam")} x1="0.8" y1="0" x2="0.2" y2="1">
            <stop offset="0%" stopColor="#eaf8e8" stopOpacity="0.22" />
            <stop offset="58%" stopColor="#94c2a2" stopOpacity="0.07" />
            <stop offset="100%" stopColor="#8eb89b" stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("bsMist")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor="#204736" stopOpacity="0.78" />
            <stop offset="55%" stopColor="#3c6e56" stopOpacity="0.22" />
            <stop offset="100%" stopColor="#1f4232" stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("bsPot")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor="#582514" />
            <stop offset="30%" stopColor="#ca6a45" />
            <stop offset="68%" stopColor="#944629" />
            <stop offset="100%" stopColor="#421c0e" />
          </linearGradient>
          <linearGradient id={id("bsBrass")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor="#66451b" />
            <stop offset="38%" stopColor="#f5db9e" />
            <stop offset="76%" stopColor="#b07c38" />
            <stop offset="100%" stopColor="#472d0f" />
          </linearGradient>
          <radialGradient id={id("bsFly")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor="#fff9d4" stopOpacity="0.98" />
            <stop offset="42%" stopColor="#f2c45e" stopOpacity="0.44" />
            <stop offset="100%" stopColor="#f0c05a" stopOpacity="0" />
          </radialGradient>

          {/* Shared glass reflection & default incense */}
          <linearGradient id={id("glassGlint")} x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stopColor="#ffffff" stopOpacity="0.08" />
            <stop offset="35%" stopColor="#ffffff" stopOpacity="0.02" />
            <stop offset="100%" stopColor="#ffffff" stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("pot")} x1="0" y1="0" x2="1" y2="0.15">
            <stop offset="0%" stopColor="#1e110c" />
            <stop offset="28%" stopColor="#5e3c2b" />
            <stop offset="52%" stopColor="#7a513c" />
            <stop offset="76%" stopColor="#3e2419" />
            <stop offset="100%" stopColor="#190d09" />
          </linearGradient>
          <linearGradient id={id("censerBrass")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor="#5a3b1c" />
            <stop offset="30%" stopColor="#f2d5a7" />
            <stop offset="58%" stopColor="#c99558" />
            <stop offset="100%" stopColor="#4a2f15" />
          </linearGradient>
          <radialGradient id={id("ashBed")} cx="50%" cy="45%" r="55%">
            <stop offset="0%" stopColor="#b09e8e" />
            <stop offset="58%" stopColor="#7d6c5e" />
            <stop offset="100%" stopColor="#42342b" />
          </radialGradient>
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
          <filter id={id("phongBrass")} x="-14%" y="-14%" width="128%" height="128%" colorInterpolationFilters="sRGB">
            <feGaussianBlur in="SourceAlpha" stdDeviation="1.05" result="blur" />
            <feSpecularLighting in="blur" surfaceScale="2.6" specularConstant="0.95" specularExponent="22" lightingColor="#ffebd0" result="spec">
              <fePointLight x="38" y="189" z="58" />
            </feSpecularLighting>
            <feComposite in="spec" in2="SourceAlpha" operator="in" result="specMask" />
            <feComposite in="SourceGraphic" in2="specMask" operator="arithmetic" k1="0" k2="1" k3="0.50" k4="0" />
          </filter>
          <filter id={id("stonewareBump")} x="-8%" y="-8%" width="116%" height="116%" colorInterpolationFilters="sRGB">
            <feTurbulence type="fractalNoise" baseFrequency="0.45 0.14" numOctaves="3" seed="4" result="noise" />
            <feDiffuseLighting in="noise" lightingColor="#ffdcb8" surfaceScale="1.1" diffuseConstant="1.12" result="diff">
              <fePointLight x="38" y="188" z="46" />
            </feDiffuseLighting>
            <feComposite in="SourceGraphic" in2="diff" operator="arithmetic" k1="0.72" k2="0.52" k3="0.06" k4="0" result="shaded" />
            <feComposite in="shaded" in2="SourceAlpha" operator="in" />
          </filter>
          <clipPath id={id("arch")}>
            <path d="M 110 354 L 110 208 C 110 134 158 88 226 88 L 226 354 Z" />
          </clipPath>
          <clipPath id={id("c9GlassClip")}>
            <path d="M 111 348.5 L 111 208 A 115 119 0 0 1 226 89 L 226 348.5 Z" />
          </clipPath>
          <linearGradient id={id("c9ArchOut")} x1="0" y1="0.22" x2="0.95" y2="0.82">
            <stop offset="0%" stopColor={c9.archOut0} />
            <stop offset="36%" stopColor={c9.archOut1} />
            <stop offset="76%" stopColor={c9.archOut2} />
            <stop offset="100%" stopColor={c9.archOut3} />
          </linearGradient>
          <linearGradient id={id("c9ArchInner")} x1="0" y1="0.4" x2="1" y2="0.18">
            <stop offset="0%" stopColor={c9.archIn0} />
            <stop offset="50%" stopColor={c9.archIn1} />
            <stop offset="100%" stopColor={c9.archIn2} />
          </linearGradient>
          <linearGradient id={id("c9JambLeft")} x1="0" y1="0.45" x2="1" y2="0.45">
            <stop offset="0%" stopColor={c9.jambL0} />
            <stop offset="36%" stopColor={c9.jambL1} />
            <stop offset="74%" stopColor={c9.jambL2} />
            <stop offset="100%" stopColor={c9.jambL3} />
          </linearGradient>
          <linearGradient id={id("c9JambArch")} x1="0" y1="0.88" x2="0.92" y2="0.06">
            <stop offset="0%" stopColor={c9.jambA0} />
            <stop offset="40%" stopColor={c9.jambA1} />
            <stop offset="74%" stopColor={c9.jambA2} />
            <stop offset="100%" stopColor={c9.jambA3} />
          </linearGradient>
          <linearGradient id={id("c9SatinBevel")} x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stopColor={isLight ? "#f4e4d0" : "#7c5e47"} stopOpacity="0.34" />
            <stop offset="42%" stopColor={isLight ? "#f6dec0" : "#c4895c"} stopOpacity="0.52" />
            <stop offset="60%" stopColor={isLight ? "#ffe8cc" : "#d49868"} stopOpacity="0.62" />
            <stop offset="88%" stopColor={isLight ? "#e5c8a6" : "#8b6447"} stopOpacity="0.40" />
            <stop offset="100%" stopColor={isLight ? "#d4b492" : "#5a402e"} stopOpacity="0.26" />
          </linearGradient>
          <linearGradient id={id("c9WoodMulV")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={c9.mulV0} />
            <stop offset="28%" stopColor={c9.mulV1} />
            <stop offset="72%" stopColor={c9.mulV2} />
            <stop offset="100%" stopColor={c9.mulV3} />
          </linearGradient>
          <linearGradient id={id("c9WoodMulH")} x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stopColor={c9.mulH0} />
            <stop offset="30%" stopColor={c9.mulH1} />
            <stop offset="74%" stopColor={c9.mulH2} />
            <stop offset="100%" stopColor={c9.mulH3} />
          </linearGradient>
          <linearGradient id={id("c9BayDeck")} x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stopColor={c9.bay0} stopOpacity="1" />
            <stop offset="42%" stopColor={c9.bay1} stopOpacity="1" />
            <stop offset="76%" stopColor={c9.bay2} stopOpacity="0.72" />
            <stop offset="100%" stopColor={c9.bay3} stopOpacity="0" />
          </linearGradient>
          <radialGradient id={id("c9BayMoon")} cx="64%" cy="18%" r="68%">
            <stop offset="0%" stopColor="#bdd8ff" stopOpacity={isLight ? "0.10" : "0.18"} />
            <stop offset="60%" stopColor="#9cbce8" stopOpacity="0.04" />
            <stop offset="100%" stopColor={c9.bay1} stopOpacity="0" />
          </radialGradient>
        </defs>

        {useC9Bay ? (
          /* Design C9 Locked True 1-Point Perspective Built-In Window Bay over Live WebGL2 Glass (Dark walnut & Light oak) */
          <g className="alcove-win-hit" onClick={triggerWindow}>
            <path d="M 111 348.5 L 111 208 A 115 119 0 0 1 226 89 L 226 348.5 Z" fill="transparent" />
            <path
              d="M 90 352 L 90 207 A 136 140 0 0 1 226 67 L 226 92 A 115 119 0 0 0 111 208 L 111 348.5 Z"
              fill={c9.archShadow}
              opacity={c9.archShadowOp}
              filter={`url(#${id("bsoft")})`}
            />
            <g clipPath={`url(#${id("c9GlassClip")})`} pointerEvents="none">
              <path d="M 111 348.5 L 111 208 A 115 119 0 0 1 226 89" stroke="#070402" strokeOpacity="0.46" strokeWidth="4.8" fill="none" />
              <rect x="163.2" y="89" width="6.2" height="259.5" fill="#050302" opacity="0.34" />
              <rect x="111" y="206.8" width="115" height="6.2" fill="#050302" opacity="0.34" />
              <rect x="161.6" y="89" width="4.8" height="259.5" fill={`url(#${id("c9WoodMulV")})`} />
              <line x1="162.3" y1="102" x2="162.3" y2="348.5" stroke={c9.mulSpec} strokeOpacity="0.34" strokeWidth="0.7" />
              <rect x="111" y="205.6" width="115" height="4.8" fill={`url(#${id("c9WoodMulH")})`} />
              <line x1="111" y1="206.3" x2="226" y2="206.3" stroke={c9.mulSpec} strokeOpacity="0.36" strokeWidth="0.7" />
              <rect x="161.6" y="205.6" width="4.8" height="4.8" fill={c9.mulJoint} />
              <line x1="161.6" y1="206.3" x2="166.4" y2="206.3" stroke={c9.mulSpec} strokeOpacity="0.30" strokeWidth="0.65" />
            </g>
            <path d="M 103.5 352.5 L 111 348.5 H 226 V 352.5 Z" fill={`url(#${id("c9BayDeck")})`} pointerEvents="none" />
            <path d="M 103.5 352.5 L 111 348.5 H 226 V 352.5 Z" fill={`url(#${id("c9BayMoon")})`} pointerEvents="none" />
            <line x1="111" y1="348.5" x2="226" y2="348.5" stroke={c9.glassEdge} strokeOpacity="0.34" strokeWidth="0.7" pointerEvents="none" />
            <path d="M 103.5 352.5 L 103.5 208 L 111 208 L 111 348.5 Z" fill={`url(#${id("c9JambLeft")})`} pointerEvents="none" />
            <path d="M 103.5 208 A 122.5 126.5 0 0 1 226 81.5 L 226 89 A 115 119 0 0 0 111 208 Z" fill={`url(#${id("c9JambArch")})`} pointerEvents="none" />
            <path d="M 104 268 L 104 208 A 122 126 0 0 1 128 138 L 134 143 A 115 119 0 0 0 110.5 208 L 110.5 268 Z" fill="#e88a48" opacity="0.12" pointerEvents="none" />
            <path d="M 156 113 A 115.5 119.5 0 0 1 226 88.5" stroke="#b4cef4" strokeOpacity="0.42" strokeWidth="0.85" fill="none" pointerEvents="none" />
            <path d="M 92.5 352.5 L 92.5 208 A 133.5 137.5 0 0 1 226 70.5 L 226 76.5 A 127.5 131.5 0 0 0 98.5 208 L 98.5 352.5 Z" fill={`url(#${id("c9ArchOut")})`} pointerEvents="none" />
            <path d="M 98.5 352.5 L 98.5 208 A 127.5 131.5 0 0 1 226 76.5 L 226 82 A 122 126 0 0 0 104 208 L 104 352.5 Z" fill={`url(#${id("c9ArchInner")})`} pointerEvents="none" />
            <path d="M 93.2 352 L 93.2 208 A 132.8 136.8 0 0 1 226 71.2" stroke={`url(#${id("c9SatinBevel")})`} strokeWidth="1.25" fill="none" pointerEvents="none" />
            <path d="M 98.8 352 L 98.8 208 A 127.2 131.2 0 0 1 226 76.8" stroke={c9.bevelStroke} strokeOpacity="0.34" strokeWidth="0.8" fill="none" pointerEvents="none" />
            <path d="M 226 81.5 A 122.5 126.5 0 0 0 103.5 208 L 103.5 352.2" stroke={c9.bevelStroke} strokeOpacity="0.32" strokeWidth="0.85" fill="none" pointerEvents="none" />
          </g>
        ) : (
          <>
            {/* Carved right-flush arch frame (Light mode, non-ember themes, or WebGL2 fallback) */}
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
              {/* 1. DEFAULT — 5-Plane Rainy Night Cathedral Study Window */}
              {windowTheme === "ember" && (
            <>
              {/* Plane 1: Storm Sky + Crisp Starfield + Sculpted Crescent Moon */}
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("sky")})`} />
              <g className="alcove-twinkle alcove-twinkle--a" fill="#edf4ff">
                <circle cx="136" cy="118" r="1.1" opacity="0.68" />
                <circle cx="158" cy="102" r="1.25" opacity="0.78" />
                <circle cx="206" cy="114" r="1.0" opacity="0.62" />
                <circle cx="128" cy="166" r="0.9" opacity="0.52" />
                <circle cx="212" cy="176" r="1.1" opacity="0.64" />
              </g>
              <circle className="alcove-moon-halo" cx="180" cy="146" r="52" fill={`url(#${id("moonB")})`} />
              <path
                d="M 184 130 A 15.5 15.5 0 1 0 194 157 A 12 12 0 1 1 184 130 Z"
                fill={`url(#${id("moonD")})`}
                opacity="0.96"
              />
              {/* Layered Storm Cloud Banks */}
              <path
                d="M 106 184 Q 140 168 176 178 Q 204 166 228 176 V 202 H 106 Z"
                fill="#172438"
                opacity="0.52"
              />
              <path
                d="M 110 202 Q 152 190 192 200 Q 214 194 228 202 V 222 H 110 Z"
                fill="#1e2d42"
                opacity="0.38"
              />

              {/* Plane 2: Distant Mountain Ridge + Gabled Library Rooftops + Warm Lit Spire Windows */}
              <path
                d="M 108 286 L 134 256 L 158 272 L 188 242 L 214 264 L 228 252 V 354 H 108 Z"
                fill="#101824"
                opacity="0.82"
              />
              <path
                d="M 108 354 L 108 310 L 124 310 L 124 294 L 134 282 L 144 294 L 144 312 L 158 312 L 158 286 L 172 286 L 172 310 L 186 310 L 196 248 L 206 310 L 226 306 L 226 354 Z"
                fill="#090d14"
                opacity="0.92"
              />
              <g fill="#f2b263" opacity="0.84">
                <rect x="129" y="299" width="3.2" height="4.8" rx="0.5" />
                <rect x="135" y="299" width="3.2" height="4.8" rx="0.5" opacity="0.55" />
                <rect x="162" y="296" width="3.4" height="5" rx="0.5" />
                <rect x="194.2" y="274" width="3.6" height="6" rx="1" />
                <rect x="212" y="316" width="3.2" height="4.8" rx="0.5" />
              </g>

              {/* Plane 3: Atmospheric Valley Mist + Two-Speed Rain Streaks */}
              <rect x="108" y="246" width="120" height="108" fill={`url(#${id("mist")})`} />
              <g className="alcove-rain alcove-rain--a" stroke="#dce8f5" strokeLinecap="round" strokeWidth="1.15">
                <line x1="138" y1="88" x2="126" y2="128" />
                <line x1="168" y1="112" x2="156" y2="154" />
                <line x1="204" y1="94" x2="192" y2="134" />
                <line x1="130" y1="178" x2="116" y2="222" />
                <line x1="176" y1="186" x2="163" y2="230" />
                <line x1="214" y1="172" x2="201" y2="216" />
              </g>
              <g className="alcove-rain alcove-rain--b" stroke="#dce8f5" strokeLinecap="round" strokeWidth="0.95">
                <line x1="150" y1="96" x2="139" y2="134" />
                <line x1="190" y1="124" x2="179" y2="164" />
                <line x1="146" y1="202" x2="134" y2="242" />
                <line x1="198" y1="204" x2="186" y2="244" />
                <line x1="122" y1="136" x2="112" y2="172" />
              </g>

              {/* Plane 4: Frost Vignette + Beading Glass Rain Droplets (refraction shadow + catchlight) */}
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("glassFrost")})`} pointerEvents="none" />
              <g pointerEvents="none">
                <ellipse cx="144" cy="186" rx="2.3" ry="3.4" fill="#070c14" opacity="0.44" />
                <ellipse cx="143.6" cy="185.3" rx="1.9" ry="2.8" fill="#cde0fa" fillOpacity="0.24" stroke="#e8f2ff" strokeOpacity="0.46" strokeWidth="0.55" />
                <circle cx="143.1" cy="184.2" r="0.7" fill="#ffffff" opacity="0.82" />

                <ellipse cx="204" cy="212" rx="2.0" ry="3.0" fill="#070c14" opacity="0.40" />
                <ellipse cx="203.6" cy="211.4" rx="1.6" ry="2.4" fill="#cde0fa" fillOpacity="0.22" stroke="#e8f2ff" strokeOpacity="0.42" strokeWidth="0.5" />
                <circle cx="203.2" cy="210.4" r="0.65" fill="#ffffff" opacity="0.78" />

                <path d="M 174 236 L 172.5 256" stroke="#dce8fb" strokeOpacity="0.22" strokeWidth="0.9" strokeLinecap="round" />
                <ellipse cx="172.5" cy="257.2" rx="1.9" ry="2.6" fill="#ffdfba" fillOpacity="0.22" stroke="#fff0dc" strokeOpacity="0.44" strokeWidth="0.5" />
              </g>

              {/* Plane 5: Recessed Gothic Mullions (token-driven so Dark/Light & themes match outer arch) */}
              <g pointerEvents="none">
                <path d="M 168 92 V 354" stroke="var(--ledge-drop)" strokeWidth="5.4" />
                <path d="M 168 92 V 354" stroke="var(--ledge-shade)" strokeWidth="3.2" />
                <path d="M 166.5 210 V 354" stroke="var(--ledge-edge)" strokeOpacity="0.45" strokeWidth="0.9" />

                <path d="M 110 206 H 226" stroke="var(--ledge-drop)" strokeWidth="5.4" />
                <path d="M 110 206 H 226" stroke="var(--ledge-shade)" strokeWidth="3.2" />
                <path d="M 110 204.5 H 226" stroke="var(--ledge-edge)" strokeOpacity="0.42" strokeWidth="0.9" />

                <path d="M 110 282 H 226" stroke="var(--ledge-drop)" strokeWidth="4.8" />
                <path d="M 110 282 H 226" stroke="var(--ledge-shade)" strokeWidth="2.8" />
                <path d="M 110 280.8 H 226" stroke="var(--ledge-edge)" strokeOpacity="0.45" strokeWidth="0.9" />
              </g>
            </>
          )}

          {/* 2. OBSIDIAN — 5-Plane Sculpted Total Eclipse, Citadel Peaks & Leaded Gothic Panes */}
          {windowTheme === "obsidian" && (
            <>
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("obSky")})`} />
              {/* Plane 1: Dual-layer crisp starfield + eclipse corona + solar streamers */}
              <g className="alcove-twinkle alcove-twinkle--a" fill="#fff7e6">
                <circle cx="130" cy="112" r="1.35" />
                <circle cx="154" cy="98" r="1.0" />
                <circle cx="212" cy="108" r="1.4" />
                <circle cx="122" cy="172" r="1.1" />
                <circle cx="216" cy="186" r="1.05" />
              </g>
              <g className="alcove-twinkle alcove-twinkle--b" fill="#e8d4bc">
                <circle cx="144" cy="136" r="1.0" />
                <circle cx="164" cy="196" r="0.9" />
                <circle cx="198" cy="204" r="1.1" />
                <circle cx="128" cy="212" r="0.9" />
              </g>
              {/* Soft eclipse corona halo + delicate solar streamers (unobstructed disc) */}
              <circle className="alcove-eclipse-pulse" cx="182" cy="148" r="60" fill={`url(#${id("obCorona")})`} />
              <g stroke="#f5cba8" strokeOpacity="0.22" strokeWidth="1" strokeLinecap="round">
                <line x1="182" y1="112" x2="182" y2="122" />
                <line x1="182" y1="174" x2="182" y2="184" />
                <line x1="146" y1="148" x2="156" y2="148" />
                <line x1="208" y1="148" x2="218" y2="148" />
                <line x1="158" y1="124" x2="165" y2="131" />
                <line x1="199" y1="165" x2="206" y2="172" />
              </g>
              <circle cx="182" cy="148" r="23.2" stroke="#d88b6c" strokeOpacity="0.42" strokeWidth="3.2" />
              <circle cx="182" cy="148" r="20.2" stroke="#fff7e6" strokeWidth="2.0" opacity="0.96" />
              <circle cx="182" cy="148" r="18.6" fill="#040407" />
              {/* Backlit horizontal cloud wisps with warm copper under-rim */}
              <path
                d="M 108 186 Q 146 174 182 182 T 226 176 L 226 196 L 108 196 Z"
                fill="#181b28"
                opacity="0.54"
              />
              <path
                d="M 114 185 Q 148 175 182 182 T 224 177"
                stroke="#e89f78"
                strokeOpacity="0.28"
                strokeWidth="0.8"
              />
              {/* Plane 2: Distant jagged peaks with eclipse-lit facets + distant citadel spire */}
              <path d="M 108 354 L 108 272 L 134 242 L 156 266 L 186 222 L 212 254 L 226 236 L 226 354 Z" fill="#131623" />
              <path d="M 186 222 L 198 264 L 212 254 Z" fill="#252b40" opacity="0.76" />
              <path d="M 134 242 L 146 274 L 156 266 Z" fill="#202538" opacity="0.68" />
              <path d="M 134 242 L 156 266 L 186 222 L 212 254 L 226 236" stroke="#f5e6d8" strokeOpacity="0.30" strokeWidth="1" />
              {/* Valley volcanic mist */}
              <rect x="108" y="250" width="120" height="104" fill={`url(#${id("obMist")})`} />
              {/* Plane 3: Mid peaks with gothic watchtower & warm ember windows */}
              <path d="M 108 354 L 108 296 L 142 266 L 170 294 L 188 276 L 192 252 L 196 276 L 204 256 L 226 280 L 226 354 Z" fill="#0a0b12" />
              <path d="M 204 256 L 214 298 L 226 280 Z" fill="#181b28" opacity="0.72" />
              <path d="M 142 266 L 154 298 L 170 294 Z" fill="#151824" opacity="0.68" />
              <path d="M 142 266 L 170 294 L 204 256 L 226 280" stroke="#e2936c" strokeOpacity="0.28" strokeWidth="0.95" />
              <g fill="#f5a25b" opacity="0.86">
                <rect x="190.8" y="266" width="2.4" height="4.4" rx="0.5" />
                <rect x="140" y="284" width="2.2" height="3.6" rx="0.4" opacity="0.72" />
              </g>
              {/* Foreground obsidian crags */}
              <path d="M 108 354 L 108 318 L 136 298 L 164 318 L 196 290 L 226 312 L 226 354 Z" fill="#040407" />
              {/* Plane 4: Frost vignette + subtle condensation catchlights */}
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("glassFrost")})`} pointerEvents="none" />
              {/* Plane 5: Token-driven gothic leaded mullions (auto-adapt Dark/Light, clear of eclipse disc) */}
              <g pointerEvents="none">
                <path d="M 110 212 H 226" stroke="var(--ledge-drop)" strokeWidth="4.8" />
                <path d="M 110 212 H 226" stroke="var(--ledge-shade)" strokeWidth="2.8" />
                <path d="M 110 210.7 H 226" stroke="var(--ledge-edge)" strokeOpacity="0.45" strokeWidth="0.9" />
                <path d="M 110 286 H 226" stroke="var(--ledge-drop)" strokeWidth="4.4" />
                <path d="M 110 286 H 226" stroke="var(--ledge-shade)" strokeWidth="2.5" />
                <path d="M 110 284.8 H 226" stroke="var(--ledge-edge)" strokeOpacity="0.42" strokeWidth="0.85" />
                <path d="M 168 212 V 354" stroke="var(--ledge-drop)" strokeWidth="4.6" />
                <path d="M 168 212 V 354" stroke="var(--ledge-shade)" strokeWidth="2.6" />
                <path d="M 166.7 212 V 354" stroke="var(--ledge-edge)" strokeOpacity="0.42" strokeWidth="0.85" />
              </g>
              {/* On-click shooting star (high upper-left sky, clear of the eclipse disc) + diamond-ring flare */}
              <line
                className="alcove-shooting-star"
                x1="164"
                y1="92"
                x2="112"
                y2="138"
                stroke="#fff7e2"
                strokeWidth="1.8"
                strokeLinecap="round"
              />
              <circle className="alcove-diamond-ring" cx="198" cy="136" r="20" fill={`url(#${id("obCorona")})`} />
            </>
          )}

          {/* 3. MIDNIGHT SLATE — 5-Plane Storm Harbor, Clock Steeple, Sailboat & Beading Rain */}
          {windowTheme === "midnight" && (
            <>
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("msSky")})`} />
              {/* Plane 1: Crisp coastal stars + sculpted crescent moon + silver-rimmed storm clouds */}
              <g className="alcove-twinkle alcove-twinkle--a" fill="#e8f3ff">
                <circle cx="134" cy="108" r="1.05" opacity="0.68" />
                <circle cx="158" cy="96" r="1.2" opacity="0.76" />
                <circle cx="212" cy="106" r="1.0" opacity="0.62" />
                <circle cx="122" cy="144" r="0.9" opacity="0.48" />
              </g>
              <circle className="alcove-moon-halo" cx="186" cy="136" r="48" fill={`url(#${id("msMoonHalo")})`} />
              <path
                d="M 190 120 A 15 15 0 1 0 197 149 A 11.5 11.5 0 1 1 190 120 Z"
                fill={`url(#${id("msMoonDisc")})`}
                opacity="0.96"
              />
              <path d="M 108 164 Q 134 148 164 158 T 226 150 L 226 184 L 108 184 Z" fill="#182844" opacity="0.60" />
              <path d="M 112 162 Q 136 149 164 158 T 224 151" stroke="#a6c6f5" strokeOpacity="0.24" strokeWidth="0.85" />
              <path d="M 108 192 Q 142 180 184 190 T 226 184 L 226 208 L 108 208 Z" fill="#122038" opacity="0.48" />
              {/* Plane 2: Distant clock-tower steeple, rooftops & harbor mist */}
              <path
                d="M 108 316 L 108 262 L 126 252 L 144 262 L 144 274 L 164 274 L 174 214 L 184 274 L 204 274 L 214 254 L 226 262 L 226 316 Z"
                fill="#132138"
              />
              <circle cx="174" cy="254" r="3.6" fill="#fae09e" opacity="0.92" />
              <path d="M 174 254 L 174 251.8 M 174 254 L 175.8 254.6" stroke="#132138" strokeWidth="0.8" strokeLinecap="round" />
              <rect x="108" y="256" width="120" height="64" fill={`url(#${id("msHarborMist")})`} />
              {/* Foreground stepped gables & chimneys */}
              <path
                d="M 108 318 L 108 278 L 114 278 L 114 270 L 118 270 L 118 276 L 126 268 L 138 278 L 138 286 L 154 272 L 170 286 L 170 262 L 194 250 L 212 262 L 212 282 L 226 274 L 226 318 Z"
                fill="#0a1221"
              />
              {/* Wet roof specular highlights (brighten during lightning click!) */}
              <path
                className="alcove-roof-glint"
                d="M 126 268 L 138 278 M 154 272 L 170 286 M 194 250 L 212 262"
                stroke="#b0cffc"
                strokeOpacity="0.38"
                strokeWidth="1.2"
              />
              {/* Warm amber & cool slate lit windows + harbor quay streetlamps */}
              <g fill="#f5c97a" opacity="0.92">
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
              <g fill="#8ab8f7" opacity="0.50">
                <rect x="124" y="296" width="3.5" height="5" rx="0.5" />
                <rect x="190" y="280" width="4" height="5.5" rx="0.5" />
                <rect x="158" y="302" width="3.5" height="5" rx="0.5" />
              </g>
              {/* Plane 3: Harbor water, moored sailboat with rigging & animated reflections */}
              <rect x="108" y="316" width="120" height="38" fill={`url(#${id("msWater")})`} />
              <line x1="108" y1="316" x2="226" y2="316" stroke="#8cb6f0" strokeOpacity="0.34" strokeWidth="1" />
              <path d="M 122 332 L 148 332 L 144 338 L 126 338 Z M 135 332 L 135 304" fill="#060b14" stroke="#223859" strokeWidth="1.1" />
              <path d="M 135 306 L 125 332 M 135 308 L 145 332" stroke="#4f6f9c" strokeOpacity="0.42" strokeWidth="0.65" />
              <circle cx="138" cy="334.2" r="1" fill="#f5c97a" opacity="0.88" />
              <g className="alcove-harbor-glint" stroke="#f5c97a" strokeLinecap="round" strokeWidth="1.4">
                <line x1="118" y1="324" x2="130" y2="324" />
                <line x1="178" y1="326" x2="196" y2="326" />
                <line x1="150" y1="334" x2="164" y2="334" />
                <line x1="182" y1="340" x2="194" y2="340" />
                <line x1="202" y1="324" x2="214" y2="324" />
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
              {/* Plane 4: Frost vignette + beading glass rain droplets */}
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("glassFrost")})`} pointerEvents="none" />
              <g pointerEvents="none">
                <ellipse cx="142" cy="182" rx="2.1" ry="3.1" fill="#050a14" opacity="0.46" />
                <ellipse cx="141.6" cy="181.3" rx="1.7" ry="2.5" fill="#d4e6ff" fillOpacity="0.24" stroke="#eef6ff" strokeOpacity="0.48" strokeWidth="0.55" />
                <circle cx="141.1" cy="180.3" r="0.65" fill="#ffffff" opacity="0.86" />
                <ellipse cx="206" cy="218" rx="1.9" ry="2.8" fill="#050a14" opacity="0.42" />
                <ellipse cx="205.6" cy="217.4" rx="1.5" ry="2.2" fill="#d4e6ff" fillOpacity="0.22" stroke="#eef6ff" strokeOpacity="0.44" strokeWidth="0.5" />
                <circle cx="205.2" cy="216.5" r="0.6" fill="#ffffff" opacity="0.82" />
              </g>
              {/* Plane 5: Token-driven harbor casement mullions (auto-adapt Dark/Light) */}
              <g pointerEvents="none">
                <path d="M 164 92 V 354" stroke="var(--ledge-drop)" strokeWidth="4.8" />
                <path d="M 164 92 V 354" stroke="var(--ledge-shade)" strokeWidth="2.8" />
                <path d="M 162.7 204 V 354" stroke="var(--ledge-edge)" strokeOpacity="0.45" strokeWidth="0.85" />
                <path d="M 110 206 H 226" stroke="var(--ledge-drop)" strokeWidth="4.8" />
                <path d="M 110 206 H 226" stroke="var(--ledge-shade)" strokeWidth="2.8" />
                <path d="M 110 204.7 H 226" stroke="var(--ledge-edge)" strokeOpacity="0.44" strokeWidth="0.85" />
                <path d="M 110 282 H 226" stroke="var(--ledge-drop)" strokeWidth="4.2" />
                <path d="M 110 282 H 226" stroke="var(--ledge-shade)" strokeWidth="2.4" />
                <path d="M 110 280.9 H 226" stroke="var(--ledge-edge)" strokeOpacity="0.42" strokeWidth="0.8" />
              </g>
              {/* On-click forked lightning bolt + sheet flash */}
              <path
                className="alcove-lightning-bolt"
                d="M 164 88 L 154 134 L 166 142 L 150 198 L 158 202 L 146 244"
                stroke="#f0f7ff"
                strokeWidth="2.1"
                strokeLinecap="round"
                strokeLinejoin="round"
              />
              <rect className="alcove-lightning-flash" x="108" y="84" width="120" height="272" fill="#d9ebff" />
            </>
          )}

          {/* 4. BOTANICAL STUDY — 5-Plane Victorian Conservatory, Moonbeams, Layered Vines & Dew */}
          {windowTheme === "botanical" && (
            <>
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("bsSky")})`} />
              {/* Plane 1: Starry night sky + volumetric moonlight shafts */}
              <g className="alcove-twinkle alcove-twinkle--a" fill="#e6f5df">
                <circle cx="136" cy="110" r="1.0" opacity="0.62" />
                <circle cx="162" cy="98" r="1.15" opacity="0.72" />
                <circle cx="208" cy="116" r="1.0" opacity="0.58" />
              </g>
              <polygon className="alcove-moonbeam" points="196,84 226,84 156,354 108,354" fill={`url(#${id("bsBeam")})`} />
              <polygon className="alcove-moonbeam" points="148,84 174,84 118,286 108,244" fill={`url(#${id("bsBeam")})`} opacity="0.65" />
              {/* Plane 2: Distant forest ridge + conservatory canopy + emerald valley mist */}
              <path
                d="M 108 354 L 108 260 C 122 244 142 248 156 266 C 172 234 198 228 226 250 L 226 354 Z"
                fill="#0d231a"
              />
              <path
                d="M 108 260 C 122 244 142 248 156 266 C 172 234 198 228 226 250"
                stroke="#6ca380"
                strokeOpacity="0.22"
                strokeWidth="0.9"
              />
              <rect x="108" y="250" width="120" height="104" fill={`url(#${id("bsMist")})`} />
              {/* Plane 3: Hanging ivy vines with split-toned veined leaves */}
              <g className="alcove-vine-sway">
                <path
                  d="M 146 88 C 138 122 154 156 144 198 M 196 88 C 204 124 188 160 198 210 M 124 148 C 120 178 130 202 122 228"
                  stroke="#081a11"
                  strokeWidth="2.1"
                  strokeLinecap="round"
                />
                <g fill="#123424" stroke="#4f8c66" strokeOpacity="0.46" strokeWidth="0.65">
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
              {/* Plane 4: Frost vignette + greenhouse glass dew beads */}
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("glassFrost")})`} pointerEvents="none" />
              <g pointerEvents="none">
                <ellipse cx="136" cy="224" rx="1.9" ry="2.7" fill="#040d08" opacity="0.40" />
                <ellipse cx="135.6" cy="223.4" rx="1.5" ry="2.2" fill="#d9f5df" fillOpacity="0.24" stroke="#eefce8" strokeOpacity="0.46" strokeWidth="0.5" />
                <circle cx="135.2" cy="222.5" r="0.6" fill="#ffffff" opacity="0.82" />
                <ellipse cx="204" cy="252" rx="1.8" ry="2.5" fill="#040d08" opacity="0.38" />
                <ellipse cx="203.6" cy="251.4" rx="1.4" ry="2.0" fill="#d9f5df" fillOpacity="0.22" stroke="#eefce8" strokeOpacity="0.42" strokeWidth="0.45" />
                <circle cx="203.2" cy="250.6" r="0.55" fill="#ffffff" opacity="0.80" />
              </g>
              {/* Plane 5: Token-driven Victorian conservatory mullions + gilded boss medallions */}
              <g pointerEvents="none">
                <line x1="168" y1="88" x2="168" y2="354" stroke="var(--ledge-drop)" strokeWidth="4.4" />
                <line x1="168" y1="88" x2="168" y2="354" stroke="var(--ledge-shade)" strokeWidth="2.4" />
                <line x1="166.9" y1="88" x2="166.9" y2="354" stroke="var(--ledge-edge)" strokeOpacity="0.55" strokeWidth="0.85" />
                <line x1="110" y1="204" x2="226" y2="204" stroke="var(--ledge-drop)" strokeWidth="4.4" />
                <line x1="110" y1="204" x2="226" y2="204" stroke="var(--ledge-shade)" strokeWidth="2.4" />
                <line x1="110" y1="202.9" x2="226" y2="202.9" stroke="var(--ledge-edge)" strokeOpacity="0.52" strokeWidth="0.85" />
                <line x1="110" y1="280" x2="226" y2="280" stroke="var(--ledge-drop)" strokeWidth="4.0" />
                <line x1="110" y1="280" x2="226" y2="280" stroke="var(--ledge-shade)" strokeWidth="2.2" />
                <line x1="110" y1="278.9" x2="226" y2="278.9" stroke="var(--ledge-edge)" strokeOpacity="0.50" strokeWidth="0.8" />
                <path d="M 110 176 C 138 144 190 144 226 176" stroke="var(--ledge-edge)" strokeOpacity="0.46" strokeWidth="1.35" />
                <path d="M 134 132 C 154 124 184 124 204 134" stroke="var(--ledge-edge)" strokeOpacity="0.30" strokeWidth="1.1" />
                <circle cx="168" cy="204" r="3.2" fill="var(--ledge-drop)" stroke={`url(#${id("bsBrass")})`} strokeWidth="1.1" />
                <circle cx="168" cy="204" r="1.2" fill="#fff2cc" opacity="0.85" />
                <circle cx="168" cy="280" r="3.2" fill="var(--ledge-drop)" stroke={`url(#${id("bsBrass")})`} strokeWidth="1.1" />
                <circle cx="168" cy="280" r="1.2" fill="#fff2cc" opacity="0.85" />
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

          {/* 5. ALABASTER (TRUE WHITE) — Sunlit Alpine Gallery Window with Cirrus Clouds & Limestone Peaks */}
          {windowTheme === "alabaster" && (
            <>
              <rect x="108" y="84" width="120" height="272" fill={`url(#${id("alSky")})`} />
              {/* Plane 1: Morning sun halo + warm sunbeams */}
              <circle cx="186" cy="144" r="46" fill={`url(#${id("alSun")})`} />
              <circle cx="186" cy="144" r="13" fill="#fffdf8" stroke="#ebd0a7" strokeWidth="1" opacity="0.94" />
              <polygon className="alcove-moonbeam" points="194,84 226,84 150,354 108,354" fill={`url(#${id("alBeam")})`} />
              <polygon className="alcove-moonbeam" points="146,84 172,84 116,278 108,238" fill={`url(#${id("alBeam")})`} opacity="0.6" />
              {/* Soft drifting daylight clouds */}
              <g fill="#ffffff" opacity="0.88">
                <path d="M 114 176 C 122 167 136 167 144 174 C 152 170 164 172 168 179 C 156 181 124 181 114 176 Z" />
                <path d="M 164 206 C 174 198 190 198 198 204 C 208 201 218 203 224 209 C 210 211 176 211 164 206 Z" opacity="0.78" />
              </g>
              {/* Plane 2: Layered Carrara-limestone alpine peaks + valley mist */}
              <path
                d="M 108 354 L 108 266 L 136 236 L 164 260 L 194 222 L 226 248 L 226 354 Z"
                fill="#ced7e2"
              />
              <path
                d="M 136 236 L 164 260 L 194 222 L 226 248"
                stroke="#ffffff"
                strokeOpacity="0.82"
                strokeWidth="1.2"
                fill="none"
              />
              <path
                d="M 108 354 L 108 286 L 146 258 L 180 282 L 214 252 L 226 262 L 226 354 Z"
                fill="#dfe4ec"
              />
              <rect x="108" y="256" width="120" height="98" fill={`url(#${id("alMist")})`} />
              <path
                d="M 108 354 L 108 312 L 142 296 L 176 314 L 212 292 L 226 302 L 226 354 Z"
                fill="#eceff3"
              />
              {/* Plane 3: Clean gallery mullions with brushed-brass center boss */}
              <g pointerEvents="none">
                <line x1="168" y1="88" x2="168" y2="354" stroke="var(--ledge-drop)" strokeWidth="4.0" />
                <line x1="168" y1="88" x2="168" y2="354" stroke="var(--ledge-edge)" strokeWidth="2.2" />
                <line x1="110" y1="208" x2="226" y2="208" stroke="var(--ledge-drop)" strokeWidth="4.0" />
                <line x1="110" y1="208" x2="226" y2="208" stroke="var(--ledge-edge)" strokeWidth="2.2" />
                <line x1="110" y1="286" x2="226" y2="286" stroke="var(--ledge-drop)" strokeWidth="3.6" />
                <line x1="110" y1="286" x2="226" y2="286" stroke="var(--ledge-edge)" strokeWidth="2.0" />
                <circle cx="168" cy="208" r="2.8" fill={`url(#${id("alBrass")})`} />
                <circle cx="168" cy="286" r="2.6" fill={`url(#${id("alBrass")})`} />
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
          </>
        )}

        {/* ========== SCULPTED LEDGE PROPS (built to react physically with their animations) ========== */}

        {/* 1. OBSIDIAN — Sculpted Fluted Basalt Pillar Candle (click → physical molten wax drip down side + pooling) */}
        {propTheme === "obsidian" && (
          <g className="alcove-incense-hit alcove-prop--candle" onClick={triggerProp}>
            <rect x="14" y="196" width="68" height="158" fill="transparent" />
            <ellipse cx="46" cy="353" rx="33" ry="5.2" fill="#000000" opacity="0.68" filter={`url(#${id("b2")})`} />
            <ellipse cx="48" cy="352.5" rx="23" ry="3.2" fill="#000000" opacity="0.92" />
            {/* Stepped hammered-iron & copper dish */}
            <path d="M 18 338 L 78 338 L 71 350 C 60 353 36 353 25 350 Z" fill={`url(#${id("obDish")})`} />
            <path d="M 21 343.5 Q 48 347.5 75 343.5" stroke={`url(#${id("obCopper")})`} strokeWidth="1.4" fill="none" />
            <circle cx="34" cy="345.4" r="1.0" fill="#f5c8ae" opacity="0.82" />
            <circle cx="48" cy="346.2" r="1.15" fill="#ffdfcc" opacity="0.92" />
            <circle cx="62" cy="345.4" r="1.0" fill="#f5c8ae" opacity="0.82" />
            <ellipse cx="48" cy="338" rx="30" ry="4.5" fill="#1d1d25" stroke={`url(#${id("obCopper")})`} strokeOpacity="0.68" strokeWidth="1.25" />
            <ellipse cx="48" cy="338" rx="22" ry="3" fill="#0f0f14" />
            {/* Expanding melted wax pool at base on click */}
            <ellipse className="alcove-wax-puddle" cx="38" cy="338" rx="8" ry="2.2" fill="#3a3744" />
            {/* Fluted basalt wax body */}
            <path
              d="M 31 256 C 31 253 65 253 65 256 L 65 337 C 56 340 40 340 31 337 Z"
              fill={`url(#${id("obWax")})`}
              stroke="#444452"
              strokeWidth="0.9"
            />
            <path
              d="M 31 256 C 31 253 65 253 65 256 L 65 288 L 31 288 Z"
              fill={`url(#${id("obWaxGlow")})`}
              opacity="0.55"
            />
            {/* Carved vertical flutes */}
            <line x1="38" y1="262" x2="38" y2="335" stroke="#ffffff" strokeOpacity="0.10" strokeWidth="1.1" />
            <line x1="48" y1="264" x2="48" y2="336" stroke="#ffffff" strokeOpacity="0.07" strokeWidth="1.1" />
            <line x1="58" y1="262" x2="58" y2="335" stroke="#000000" strokeOpacity="0.5" strokeWidth="1.2" />
            {/* Melted wax crater rim & existing static drips */}
            <ellipse cx="48" cy="256" rx="17" ry="4.2" fill="#18151b" stroke="#857b74" strokeOpacity="0.48" strokeWidth="0.9" />
            <ellipse cx="48" cy="256.5" rx="11" ry="2.4" fill="#3b261d" opacity="0.85" />
            <path
              d="M 34 258 C 34 270 36 278 35 286 C 34 289 37 289 37 285 C 37 276 39 268 39 259 Z"
              fill="#2e2d38"
              opacity="0.92"
            />
            <path
              d="M 55 259 C 55 267 57 273 56 277 C 56 279 59 279 59 275 C 59 268 60 264 60 258 Z"
              fill="#25242e"
              opacity="0.9"
            />
            {/* Animated melting wax trail + rolling droplet on click */}
            <rect className="alcove-wax-trail" x="38.5" y="258" width="3.2" height="78" rx="1.6" fill="#3c3a47" />
            <path
              className="alcove-wax-drop"
              d="M 40.1 255 C 42.4 258.5 42.6 262 40.1 263.5 C 37.6 262 37.8 258.5 40.1 255 Z"
              fill="#5a5666"
              stroke="#9a93a6"
              strokeOpacity="0.5"
              strokeWidth="0.6"
            />
            {/* Curled charred wick */}
            <path d="M 48 256 Q 47 250 49 245" stroke="#1f1714" strokeWidth="1.7" strokeLinecap="round" />
            {/* Quiet flame (dips & recovers on click instead of generic glow blast) */}
            <g className="alcove-candle-flame">
              <path d="M 48 216 C 55 228 56 239 48 248 C 40 239 41 228 48 216 Z" fill="#e87747" />
              <path d="M 48 224 C 52.5 231 52.5 239 48 245 C 43.5 239 43.5 231 48 224 Z" fill="#ffd98a" />
              <ellipse cx="48" cy="242" rx="2.4" ry="3" fill="#8cb4ff" opacity="0.62" />
              <ellipse cx="48" cy="237" rx="2.0" ry="4.2" fill="#fffaf0" />
            </g>
            {/* Subtle rising warm ember sparks */}
            <circle className="alcove-ember-spark alcove-ember-spark--a" cx="44" cy="212" r="1.5" fill="#ffad66" />
            <circle className="alcove-ember-spark alcove-ember-spark--b" cx="52" cy="216" r="1.2" fill="#ffd4a8" />
            <circle className="alcove-ember-spark alcove-ember-spark--c" cx="48" cy="208" r="1.1" fill="#ff8e47" />
          </g>
        )}

        {/* 2. MIDNIGHT SLATE — Turned-Steel & Blown-Glass Hourglass (click → 180° physical flip + sand reset, zero glow) */}
        {propTheme === "midnight" && (
          <g className="alcove-incense-hit alcove-prop--hourglass" onClick={triggerProp}>
            <rect x="14" y="230" width="70" height="124" fill="transparent" />
            <ellipse className="alcove-hg-shadow" cx="47" cy="353" rx="32" ry="5" fill="#03060c" opacity="0.68" filter={`url(#${id("b2")})`} />
            <ellipse className="alcove-hg-shadow" cx="49" cy="352.5" rx="23" ry="3" fill="#020408" opacity="0.92" />
            <g className="alcove-hg-body">
              <path d="M 20 344 L 78 344 L 75 351 L 23 351 Z" fill={`url(#${id("msMetal")})`} />
              <rect x="23" y="339" width="52" height="5.5" rx="2" fill={`url(#${id("msMetal")})`} stroke="#d4e5ff" strokeOpacity="0.34" strokeWidth="0.8" />
              <rect x="23" y="247" width="52" height="5.5" rx="2" fill={`url(#${id("msMetal")})`} stroke="#d4e5ff" strokeOpacity="0.34" strokeWidth="0.8" />
              <path d="M 20 242 L 78 242 L 75 247 L 23 247 Z" fill={`url(#${id("msMetal")})`} />
              {/* Turned finial knobs on top plate */}
              <circle cx="27" cy="240.5" r="2.2" fill={`url(#${id("msMetal")})`} />
              <circle cx="71" cy="240.5" r="2.2" fill={`url(#${id("msMetal")})`} />
              <rect x="25.6" y="252" width="2.8" height="87" fill={`url(#${id("msMetal")})`} />
              <rect x="69.6" y="252" width="2.8" height="87" fill={`url(#${id("msMetal")})`} />
              <circle cx="27" cy="295" r="2.4" fill={`url(#${id("msMetal")})`} />
              <circle cx="71" cy="295" r="2.4" fill={`url(#${id("msMetal")})`} />
              <path
                d="M 32 252 C 32 276 45.5 287 46 295 C 45.5 303 32 314 32 339 L 66 339 C 66 314 52.5 303 52 295 C 52.5 287 66 276 66 252 Z"
                fill={`url(#${id("msGlass")})`}
                stroke="#b7d2f7"
                strokeOpacity="0.52"
                strokeWidth="1.2"
              />
              <path d="M 36.5 272 Q 49 276 61.5 272 C 58 282 52 288 49 294 C 46 288 40 282 36.5 272 Z" fill={`url(#${id("msSand")})`} />
              <ellipse cx="49" cy="272" rx="12.5" ry="2.2" fill="#f7dea6" opacity="0.82" />
              <line className="alcove-sand-stream" x1="49" y1="295" x2="49" y2="332" stroke="#fff2c9" strokeWidth="1.6" strokeDasharray="2 3" />
              <path d="M 34 338 C 39 322 45 316 49 316 C 53 316 59 322 64 338 Z" fill={`url(#${id("msSand")})`} />
              <path d="M 36 258 C 36 270 40 278 43 283" stroke="#ffffff" strokeOpacity="0.38" strokeWidth="1.5" strokeLinecap="round" />
              <path d="M 36 332 C 36 320 40 312 43 307" stroke="#ffffff" strokeOpacity="0.28" strokeWidth="1.3" strokeLinecap="round" />
            </g>
          </g>
        )}

        {/* 3. BOTANICAL STUDY — Chained Hanging Fern Planter (dense 4-layer foliage) + Blown-Glass Bell-Jar Terrarium */}
        {propTheme === "botanical" && (
          <g className="alcove-prop--fern">
            {/* Ceiling-hung terracotta & brass fern planter (tight hitbox around foliage + bowl only) */}
            <g className="alcove-hanging-planter alcove-incense-hit" onClick={triggerProp}>
              <rect x="8" y="40" width="90" height="76" fill="transparent" />
              <g transform="translate(52, 0)">
                {/* Continuous linked brass chain up to y=-140 so it always anchors cleanly to the top edge of the Hero Alcove container */}
                <g stroke={`url(#${id("bsBrass")})`} strokeWidth="1.9" fill="none">
                  {Array.from({ length: 24 }, (_, idx) => -134 + idx * 7).map((cy) => (
                    <rect key={cy} x="-2.1" y={cy} width="4.2" height="8" rx="2.1" />
                  ))}
                  <circle cx="0" cy="34" r="3.6" />
                </g>
                <path d="M 0 37.5 L -23 72 M 0 37.5 L 0 72 M 0 37.5 L 23 72" stroke={`url(#${id("bsBrass")})`} strokeOpacity="0.82" strokeWidth="1.25" />

                {/* Dense 4-layer hanging fern foliage (zero floating orbs) */}
                <g className="alcove-fern-fronds">
                  <g fill="#213f2c">
                    <ellipse cx="0" cy="65" rx="23" ry="11" />
                    <ellipse cx="-18" cy="64" rx="13" ry="7.5" transform="rotate(-18 -18 64)" />
                    <ellipse cx="18" cy="64" rx="13" ry="7.5" transform="rotate(18 18 64)" />
                    <ellipse cx="-8" cy="56" rx="11" ry="6.5" transform="rotate(-12 -8 56)" />
                    <ellipse cx="9" cy="56" rx="11" ry="6.5" transform="rotate(14 9 56)" />
                  </g>
                  <g stroke="#3c6b4a" strokeWidth="1.6" strokeLinecap="round" fill="none">
                    <path d="M -12 70 C -31 54 -48 61 -58 82" />
                    <path d="M -15 72 C -34 73 -46 90 -43 114" />
                    <path d="M -8 67 C -22 42 -38 39 -50 52" />
                    <path d="M -2 65 C -6 38 5 32 13 45" />
                    <path d="M 8 67 C 24 42 42 44 53 62" />
                    <path d="M 13 70 C 33 64 49 76 54 98" />
                    <path d="M 15 73 C 28 81 34 98 28 118" />
                    <path d="M -5 72 C -16 83 -20 99 -14 116" />
                  </g>
                  <g fill="#4f855d">
                    <ellipse cx="-26" cy="62" rx="6.5" ry="2.8" transform="rotate(-24 -26 62)" />
                    <ellipse cx="-36" cy="61" rx="6" ry="2.6" transform="rotate(-12 -36 61)" />
                    <ellipse cx="-46" cy="66" rx="5.5" ry="2.4" transform="rotate(-38 -46 66)" />
                    <ellipse cx="-52" cy="74" rx="4.8" ry="2.2" transform="rotate(-52 -52 74)" />
                    <ellipse cx="-28" cy="76" rx="6" ry="2.6" transform="rotate(-56 -28 76)" />
                    <ellipse cx="-37" cy="86" rx="5.8" ry="2.4" transform="rotate(-70 -37 86)" />
                    <ellipse cx="-41" cy="100" rx="5.2" ry="2.2" transform="rotate(-82 -41 100)" />
                    <ellipse cx="-20" cy="50" rx="6" ry="2.6" transform="rotate(14 -20 50)" />
                    <ellipse cx="-31" cy="45" rx="5.5" ry="2.4" transform="rotate(6 -31 45)" />
                    <ellipse cx="-41" cy="47" rx="4.8" ry="2.2" transform="rotate(-16 -41 47)" />
                    <ellipse cx="-3" cy="48" rx="5.6" ry="2.6" transform="rotate(-68 -3 48)" />
                    <ellipse cx="5" cy="42" rx="5.2" ry="2.4" transform="rotate(-40 5 42)" />
                    <ellipse cx="21" cy="54" rx="6.5" ry="2.8" transform="rotate(24 21 54)" />
                    <ellipse cx="32" cy="50" rx="6" ry="2.6" transform="rotate(16 32 50)" />
                    <ellipse cx="43" cy="55" rx="5.2" ry="2.3" transform="rotate(34 43 55)" />
                    <ellipse cx="29" cy="69" rx="6.5" ry="2.8" transform="rotate(18 29 69)" />
                    <ellipse cx="40" cy="74" rx="5.8" ry="2.4" transform="rotate(38 40 74)" />
                    <ellipse cx="48" cy="86" rx="5.2" ry="2.3" transform="rotate(56 48 86)" />
                    <ellipse cx="26" cy="88" rx="5.6" ry="2.4" transform="rotate(74 26 88)" />
                    <ellipse cx="29" cy="101" rx="5.2" ry="2.2" transform="rotate(86 29 101)" />
                    <ellipse cx="-14" cy="90" rx="5.2" ry="2.3" transform="rotate(-74 -14 90)" />
                    <ellipse cx="-17" cy="103" rx="4.8" ry="2.1" transform="rotate(-84 -17 103)" />
                  </g>
                  <g fill="#73ad81">
                    <ellipse cx="-13" cy="65" rx="7.5" ry="3.3" transform="rotate(-22 -13 65)" />
                    <ellipse cx="0" cy="62" rx="8.2" ry="3.5" />
                    <ellipse cx="13" cy="65" rx="7.5" ry="3.3" transform="rotate(22 13 65)" />
                    <ellipse cx="-7" cy="57" rx="6.2" ry="2.8" transform="rotate(-35 -7 57)" />
                    <ellipse cx="7" cy="57" rx="6.2" ry="2.8" transform="rotate(35 7 57)" />
                    <ellipse cx="-31" cy="66" rx="5.2" ry="2.3" transform="rotate(-28 -31 66)" />
                    <ellipse cx="-34" cy="93" rx="4.8" ry="2.1" transform="rotate(-76 -34 93)" />
                    <ellipse cx="28" cy="60" rx="5.2" ry="2.3" transform="rotate(24 28 60)" />
                    <ellipse cx="38" cy="65" rx="4.8" ry="2.1" transform="rotate(36 38 65)" />
                    <ellipse cx="23" cy="94" rx="4.6" ry="2" transform="rotate(78 23 94)" />
                  </g>
                </g>

                {/* Ribbed terracotta planter bowl with brass rim */}
                <path d="M -25 72 H 25 C 23 91 13 101 0 101 C -13 101 -23 91 -25 72 Z" fill={`url(#${id("bsPot")})`} stroke="#c46c48" strokeOpacity="0.48" strokeWidth="0.9" />
                <path d="M -15 74 C -14 87 -9 96 -5 99 M 0 74 V 100 M 15 74 C 14 87 9 96 5 99" stroke="#461e10" strokeOpacity="0.42" strokeWidth="1.1" />
                <rect x="-27" y="69" width="54" height="4.5" rx="2.2" fill={`url(#${id("bsBrass")})`} />
              </g>
            </g>

            {/* Blown-glass bell-jar terrarium resting on alcove ledge (own click → sprig rustle, firefly flight, rising motes, glass glint) */}
            <ellipse cx="50" cy="353" rx="29" ry="4.8" fill="#040906" opacity="0.68" filter={`url(#${id("b2")})`} />
            <ellipse cx="52" cy="352.5" rx="21" ry="2.8" fill="#020604" opacity="0.92" />
            <g className="alcove-incense-hit alcove-prop--jar" onClick={triggerJar}>
              <rect x="27" y="280" width="50" height="74" fill="transparent" />
              <g transform="translate(52, 351)">
                <rect x="-25" y="-7" width="50" height="7" rx="2.2" fill="#3a281b" stroke={`url(#${id("bsBrass")})`} strokeOpacity="0.68" strokeWidth="1.0" />
                <line x1="-22" y1="-3.5" x2="22" y2="-3.5" stroke={`url(#${id("bsBrass")})`} strokeOpacity="0.45" strokeWidth="0.8" />
                <circle cx="-16" cy="-3.5" r="0.9" fill="#f5db9e" opacity="0.82" />
                <circle cx="0" cy="-3.5" r="1.0" fill="#fff2cc" opacity="0.9" />
                <circle cx="16" cy="-3.5" r="0.9" fill="#f5db9e" opacity="0.82" />
                <path d="M -19 -7 C -14 -17 12 -19 19 -7 Z" fill="#2c4f37" />
                <g className="alcove-jar-sprig">
                  <path d="M 0 -12 C -8 -27 -12 -40 -8 -49 M 0 -12 C 7 -29 13 -39 10 -47 M 0 -12 C 0 -25 2 -39 0 -54" stroke="#6fa67c" strokeWidth="1.8" strokeLinecap="round" />
                  <ellipse cx="-8" cy="-49" rx="3.2" ry="1.6" transform="rotate(-40 -8 -49)" fill="#73ad81" />
                  <ellipse cx="10" cy="-47" rx="3.2" ry="1.6" transform="rotate(40 10 -47)" fill="#73ad81" />
                  <ellipse cx="0" cy="-54" rx="1.6" ry="3.2" fill="#8cc79a" />
                </g>
                <g className="alcove-terrarium-glow">
                  <g className="alcove-jar-firefly">
                    <circle cx="-3" cy="-32" r="9" fill={`url(#${id("bsFly")})`} />
                    <circle cx="-3" cy="-32" r="1.9" fill="#fffbe0" />
                  </g>
                </g>
                <circle className="alcove-jar-mote alcove-jar-mote--a" cx="-9" cy="-18" r="1.2" fill="#fff3b8" />
                <circle className="alcove-jar-mote alcove-jar-mote--b" cx="7" cy="-16" r="1" fill="#e8ffd0" />
                <circle className="alcove-jar-mote alcove-jar-mote--c" cx="2" cy="-22" r="0.9" fill="#fffbe0" />
                <path d="M -21 -7 V -37 C -21 -56 -12 -66 0 -66 C 12 -66 21 -56 21 -37 V -7 Z" fill="rgba(220, 245, 228, 0.08)" stroke="#d8ecd9" strokeOpacity="0.34" strokeWidth="1.2" />
                <path d="M -15 -39 C -15 -51 -10 -58 -4 -60" stroke="#ffffff" strokeOpacity="0.36" strokeWidth="1.5" strokeLinecap="round" />
                <path className="alcove-jar-glint" d="M 8 -60 C 14 -55 17 -47 17 -38 V -14" stroke="#ffffff" strokeOpacity="0.7" strokeWidth="1.6" strokeLinecap="round" />
                <circle cx="0" cy="-69.5" r="3.4" fill={`url(#${id("bsBrass")})`} />
              </g>
            </g>

            {/* Detached fern leaflets that flutter down on click */}
            <ellipse className="alcove-leaf-fall alcove-leaf-fall--a" cx="30" cy="96" rx="5" ry="2.1" fill="#5b966e" />
            <ellipse className="alcove-leaf-fall alcove-leaf-fall--b" cx="72" cy="94" rx="4.8" ry="2" fill="#467d59" />
            <ellipse className="alcove-leaf-fall alcove-leaf-fall--c" cx="54" cy="108" rx="4.5" ry="1.9" fill="#76b087" />
          </g>
        )}

        {/* 4. ALABASTER (TRUE WHITE) — Sculpted Glazed Porcelain Tea Vessel & Brass Saucer */}
        {propTheme === "alabaster" && (
          <g className="alcove-incense-hit" onClick={triggerProp}>
            <rect x="14" y="264" width="84" height="92" fill="transparent" />
            {/* Soft daylight ambient shadow on marble ledge */}
            <ellipse cx="56" cy="352.5" rx="34" ry="5" fill="#161412" opacity="0.16" filter={`url(#${id("b2")})`} />
            <ellipse cx="56" cy="351.8" rx="24" ry="2.8" fill="#161412" opacity="0.22" />
            {/* Gentle rising tea steam wisps */}
            <path
              className="alcove-smoke alcove-smoke--a"
              d="M 52 308 C 48 294 56 284 52 270 C 49 260 55 250 53 240"
              stroke="#c9c4be"
              strokeOpacity="0.52"
              strokeWidth="2.0"
              strokeLinecap="round"
              fill="none"
            />
            <path
              className="alcove-smoke alcove-smoke--b"
              d="M 60 309 C 64 296 58 286 62 274 C 65 264 60 255 62 246"
              stroke="#d6d1cb"
              strokeOpacity="0.44"
              strokeWidth="1.6"
              strokeLinecap="round"
              fill="none"
            />
            {/* Carrara saucer with brushed-brass rim */}
            <ellipse cx="56" cy="348.5" rx="28" ry="5.2" fill={`url(#${id("alPorc")})`} stroke={`url(#${id("alBrass")})`} strokeWidth="1.2" />
            <ellipse cx="56" cy="347.5" rx="20" ry="3.0" fill="#e6e4e0" opacity="0.65" />
            {/* Fluted porcelain vessel handle */}
            <path
              d="M 73 324 C 85 322 86 339 72 341"
              stroke={`url(#${id("alPorc")})`}
              strokeWidth="3.6"
              strokeLinecap="round"
              fill="none"
            />
            <path
              d="M 73 324 C 85 322 86 339 72 341"
              stroke="#b8b4ae"
              strokeOpacity="0.45"
              strokeWidth="0.9"
              fill="none"
            />
            {/* Porcelain vessel body */}
            <path
              d="M 35 318 C 34 338 41 347 56 347 C 71 347 78 338 77 318 Z"
              fill={`url(#${id("alPorc")})`}
              stroke="#c8c4be"
              strokeWidth="0.9"
            />
            {/* Delicate vertical porcelain flutes + bright glaze highlight */}
            <path d="M 45 323 C 44 333 46 341 49 345 M 56 323 V 346 M 67 323 C 68 333 66 341 63 345" stroke="#c7c3bd" strokeOpacity="0.45" strokeWidth="0.9" fill="none" />
            <path d="M 42 323 C 41 331 43 338 46 342" stroke="#ffffff" strokeOpacity="0.9" strokeWidth="2.0" strokeLinecap="round" fill="none" />
            {/* Brushed-brass collar & lid with finial */}
            <path d="M 35.4 321.5 Q 56 326.5 76.6 321.5" stroke={`url(#${id("alBrass")})`} strokeWidth="1.6" fill="none" />
            <ellipse cx="56" cy="318" rx="21.5" ry="4.6" fill={`url(#${id("alPorc")})`} stroke={`url(#${id("alBrass")})`} strokeWidth="1.2" />
            <path d="M 42 317.5 C 46 310.5 66 310.5 70 317.5" fill={`url(#${id("alPorc")})`} stroke="#c8c4be" strokeWidth="0.8" />
            <circle cx="56" cy="310.2" r="2.8" fill={`url(#${id("alBrass")})`} />
            <circle cx="55.2" cy="309.4" r="0.9" fill="#ffffff" opacity="0.9" />
          </g>
        )}

        {/* 5. DEFAULT — Sculpted Stoneware & Burnished Brass Tripod Incense Censer */}
        {propTheme === "ember" && (
          <>
            {/* Layered silky SVG smoke ribbons (fallback when WebGL2 curl-noise atmosphere pass is inactive) */}
            {!useGlAtmo && (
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
                    d="M 37 180 C 50 154 28 130 43 102 C 53 82 34 58 42 36"
                    stroke={`url(#${id("smoke")})`}
                    strokeWidth="3.4"
                    strokeLinecap="round"
                    opacity="0.82"
                  />
                  <path
                    className="alcove-smoke alcove-smoke--c"
                    d="M 38 186 C 31 162 45 142 34 118 C 28 100 44 82 38 64"
                    stroke={`url(#${id("smoke")})`}
                    strokeWidth="4.6"
                    strokeLinecap="round"
                    opacity="0.56"
                  />
                </g>
                <path
                  className="alcove-smoke alcove-smoke--b"
                  d="M 38 186 C 34 170 43 156 37 140 C 33 128 41 116 38 104"
                  stroke="#f8e9d6"
                  strokeOpacity="0.34"
                  strokeWidth="1.2"
                  strokeLinecap="round"
                  fill="none"
                />
              </>
            )}

            <g className="alcove-incense-hit" onClick={triggerProp}>
              <rect x="14" y="172" width="76" height="182" fill="transparent" />

              {/* 2-stage grounded shadow (adapts to Dark walnut & Light oak shelf deck) */}
              <ellipse cx="49" cy="353" rx="33" ry="5" fill={c9.censerShadow} opacity={c9.censerShadowOp} filter={`url(#${id("b2")})`} />
              <ellipse cx="54" cy="352.4" rx="22" ry="3" fill={c9.censerShadow} opacity={c9.censerCoreOp} />

              {/* Phong-lit hammered-brass tripod feet & ear handles */}
              <g filter={`url(#${id("phongBrass")})`}>
                <path d="M 35 344 L 32 352.5 C 32 353.5 36.5 353.5 37.5 352 L 40 345 Z" fill={`url(#${id("censerBrass")})`} />
                <path d="M 51.5 346 L 51 353 C 51 354 57 354 57 353 L 56.5 346 Z" fill={`url(#${id("censerBrass")})`} />
                <path d="M 73 344 L 76 352.5 C 76 353.5 71.5 353.5 70.5 352 L 68 345 Z" fill={`url(#${id("censerBrass")})`} />
                <path
                  d="M 31 324 C 22.5 323 22 332 29 334 C 31 334.5 32 333 32 331"
                  stroke={`url(#${id("censerBrass")})`}
                  strokeWidth="2.5"
                  strokeLinecap="round"
                  fill="none"
                />
                <path
                  d="M 77 324 C 85.5 323 86 332 79 334 C 77 334.5 76 333 76 331"
                  stroke={`url(#${id("censerBrass")})`}
                  strokeWidth="2.5"
                  strokeLinecap="round"
                  fill="none"
                />
              </g>

              {/* Sculpted stoneware censer belly with diffuse ceramic texture & warm ember catchlight */}
              <path
                d="M 30 321 C 29 339 37 349 54 349 C 71 349 79 339 78 321 Z"
                fill={`url(#${id("pot")})`}
                filter={`url(#${id("stonewareBump")})`}
                stroke="#a37256"
                strokeOpacity="0.45"
                strokeWidth="0.85"
              />
              <path d="M 41 329 C 40 338 43 345 46 348 M 54 330 V 349 M 67 329 C 68 338 65 345 62 348" stroke="#180c08" strokeOpacity="0.42" strokeWidth="1.15" fill="none" />
              <path d="M 37 327 C 35 334 37 341 42 345" stroke="#ffca90" strokeOpacity="0.34" strokeWidth="2.2" strokeLinecap="round" fill="none" />

              {/* Phong-lit hammered-brass collar, studs & rim */}
              <g filter={`url(#${id("phongBrass")})`}>
                <path d="M 30.8 327.5 Q 54 333.6 77.2 327.5" stroke={`url(#${id("censerBrass")})`} strokeWidth="2.2" fill="none" />
                <path d="M 31.4 330.3 Q 54 336.1 76.6 330.3" stroke="#1b0f0a" strokeOpacity="0.6" strokeWidth="0.9" fill="none" />
                <circle cx="42" cy="329.8" r="1.15" fill="#fae2b2" />
                <circle cx="54" cy="330.8" r="1.35" fill="#fff4d8" />
                <circle cx="66" cy="329.8" r="1.15" fill="#fae2b2" />
                <ellipse cx="54" cy="321" rx="24.2" ry="5.8" fill="#1b0e09" stroke={`url(#${id("censerBrass")})`} strokeWidth="1.9" />
              </g>
              <ellipse cx="54" cy="321.8" rx="18.6" ry="3.8" fill={`url(#${id("ashBed")})`} />
              <path d="M 42 322.5 Q 54 316.2 66 322.5 Z" fill="#baa898" opacity="0.82" />
              <circle cx="48" cy="321.5" r="0.9" fill="#e5d7c9" opacity="0.84" />
              <circle cx="59" cy="322.1" r="0.8" fill="#e5d7c9" opacity="0.76" />

              {/* Bamboo base + sandalwood incense stick + pale ash tip */}
              <path d="M 52.4 321.5 L 54.6 321.5 L 51.8 294 L 49.8 294 Z" fill="#c49b62" />
              <path d="M 49.4 295 L 52.3 295 L 40.0 191.5 L 36.4 191.5 Z" fill={`url(#${id("stick")})`} />
              <path d="M 36.4 191.5 L 40.0 191.5 L 39.3 186.8 L 36.8 186.8 Z" fill="#bdb0a4" />
              {!useGlAtmo && (
                <>
                  <circle className="alcove-ember-halo" cx="38" cy="189" r="24" fill={`url(#${id("ember")})`} />
                  <ellipse className="alcove-ember-core" cx="38" cy="190" rx="3.4" ry="4.6" transform="rotate(-7 38 190)" fill="#e87747" />
                  <circle className="alcove-ember-core" cx="38" cy="188.8" r="1.9" fill="#fff0be" />
                  <circle className="alcove-ember-spark alcove-ember-spark--a" cx="35" cy="184" r="1.3" fill="#ffd99a" />
                  <circle className="alcove-ember-spark alcove-ember-spark--b" cx="41" cy="182" r="1.1" fill="#f08242" />
                  <circle className="alcove-ember-spark alcove-ember-spark--c" cx="38" cy="179" r="1.0" fill="#fff4cc" />
                </>
              )}
            </g>
          </>
        )}
      </svg>
    </div>
  );
}

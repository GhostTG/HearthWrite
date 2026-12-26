import { HERO_ALCOVE_SVG_COLORS as HWA } from "../../../tokens/palettes/heroWindowAlcove";
export type AlcoveThemeKey = "ember" | "obsidian" | "alabaster" | "midnight" | "botanical";
export type AlcoveC9Palette = Record<string, string>;

export function HeroWindowAlcoveDefs({
  id,
  isLight,
  c9,
}: {
  id: (name: string) => string;
  isLight: boolean;
  c9: AlcoveC9Palette;
}) {
  return (
        <defs>
          {/* Default Rainy Night — 5-plane atmospheric upgrade */}
          <linearGradient id={id("sky")} x1="0.15" y1="0" x2="0.85" y2="1">
            <stop offset="0%" stopColor={HWA.c01} />
            <stop offset="48%" stopColor={HWA.c02} />
            <stop offset="84%" stopColor={HWA.c03} />
            <stop offset="100%" stopColor={HWA.c04} />
          </linearGradient>
          <radialGradient id={id("moonB")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor={HWA.c05} stopOpacity="0.44" />
            <stop offset="32%" stopColor={HWA.c06} stopOpacity="0.18" />
            <stop offset="68%" stopColor={HWA.c07} stopOpacity="0.06" />
            <stop offset="100%" stopColor={HWA.c08} stopOpacity="0" />
          </radialGradient>
          <radialGradient id={id("moonD")} cx="38%" cy="35%" r="65%">
            <stop offset="0%" stopColor={HWA.c09} />
            <stop offset="72%" stopColor={HWA.c10} />
            <stop offset="100%" stopColor={HWA.c11} />
          </radialGradient>
          <linearGradient id={id("mist")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor={HWA.c12} stopOpacity="0.56" />
            <stop offset="48%" stopColor={HWA.c13} stopOpacity="0.16" />
            <stop offset="100%" stopColor={HWA.c14} stopOpacity="0" />
          </linearGradient>
          <radialGradient id={id("glassFrost")} cx="50%" cy="50%" r="60%">
            <stop offset="62%" stopColor={HWA.c15} stopOpacity="0" />
            <stop offset="100%" stopColor={HWA.c16} stopOpacity="0.48" />
          </radialGradient>

          {/* Obsidian Eclipse & Sculpted Basalt Pillar Candle */}
          <linearGradient id={id("obSky")} x1="0.1" y1="0" x2="0.2" y2="1">
            <stop offset="0%" stopColor={HWA.c17} />
            <stop offset="48%" stopColor={HWA.c18} />
            <stop offset="82%" stopColor={HWA.c19} />
            <stop offset="100%" stopColor={HWA.c20} />
          </linearGradient>
          <radialGradient id={id("obCorona")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor={HWA.c21} stopOpacity="0.76" />
            <stop offset="28%" stopColor={HWA.c22} stopOpacity="0.34" />
            <stop offset="60%" stopColor={HWA.c23} stopOpacity="0.11" />
            <stop offset="100%" stopColor={HWA.c24} stopOpacity="0" />
          </radialGradient>
          <linearGradient id={id("obMist")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor={HWA.c25} stopOpacity="0.76" />
            <stop offset="52%" stopColor={HWA.c26} stopOpacity="0.34" />
            <stop offset="100%" stopColor={HWA.c26} stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("obWax")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={HWA.c27} />
            <stop offset="26%" stopColor={HWA.c28} />
            <stop offset="54%" stopColor={HWA.c29} />
            <stop offset="82%" stopColor={HWA.c30} />
            <stop offset="100%" stopColor={HWA.c31} />
          </linearGradient>
          <radialGradient id={id("obWaxGlow")} cx="50%" cy="0%" r="90%">
            <stop offset="0%" stopColor={HWA.c32} stopOpacity="0.68" />
            <stop offset="44%" stopColor={HWA.c33} stopOpacity="0.26" />
            <stop offset="100%" stopColor={HWA.c34} stopOpacity="0" />
          </radialGradient>
          <linearGradient id={id("obDish")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={HWA.c35} />
            <stop offset="34%" stopColor={HWA.c36} />
            <stop offset="68%" stopColor={HWA.c37} />
            <stop offset="100%" stopColor={HWA.c38} />
          </linearGradient>
          <linearGradient id={id("obCopper")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={HWA.c39} />
            <stop offset="34%" stopColor={HWA.c40} />
            <stop offset="68%" stopColor={HWA.c34} />
            <stop offset="100%" stopColor={HWA.c41} />
          </linearGradient>

          {/* Alabaster (True White) Sunlit Alpine Sky & Glazed Porcelain Tea Vessel */}
          <linearGradient id={id("alSky")} x1="0.1" y1="0" x2="0.2" y2="1">
            <stop offset="0%" stopColor={HWA.c42} />
            <stop offset="48%" stopColor={HWA.c43} />
            <stop offset="86%" stopColor={HWA.c44} />
            <stop offset="100%" stopColor={HWA.c45} />
          </linearGradient>
          <radialGradient id={id("alSun")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor={HWA.c45} stopOpacity="0.96" />
            <stop offset="38%" stopColor={HWA.c46} stopOpacity="0.48" />
            <stop offset="100%" stopColor={HWA.c45} stopOpacity="0" />
          </radialGradient>
          <linearGradient id={id("alBeam")} x1="0.8" y1="0" x2="0.1" y2="1">
            <stop offset="0%" stopColor={HWA.c47} stopOpacity="0.44" />
            <stop offset="60%" stopColor={HWA.c48} stopOpacity="0.14" />
            <stop offset="100%" stopColor={HWA.c45} stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("alMist")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor={HWA.c45} stopOpacity="0.72" />
            <stop offset="60%" stopColor={HWA.c49} stopOpacity="0.22" />
            <stop offset="100%" stopColor={HWA.c45} stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("alPorc")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={HWA.c50} />
            <stop offset="28%" stopColor={HWA.c45} />
            <stop offset="64%" stopColor={HWA.c51} />
            <stop offset="100%" stopColor={HWA.c52} />
          </linearGradient>
          <linearGradient id={id("alBrass")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={HWA.c53} />
            <stop offset="36%" stopColor={HWA.c54} />
            <stop offset="72%" stopColor={HWA.c55} />
            <stop offset="100%" stopColor={HWA.c56} />
          </linearGradient>

          {/* Midnight Slate Harbor & Sculpted Brass-Steel Hourglass */}
          <linearGradient id={id("msSky")} x1="0.1" y1="0" x2="0.2" y2="1">
            <stop offset="0%" stopColor={HWA.c57} />
            <stop offset="46%" stopColor={HWA.c58} />
            <stop offset="82%" stopColor={HWA.c59} />
            <stop offset="100%" stopColor={HWA.c60} />
          </linearGradient>
          <radialGradient id={id("msMoonHalo")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor={HWA.c61} stopOpacity="0.46" />
            <stop offset="42%" stopColor={HWA.c62} stopOpacity="0.16" />
            <stop offset="76%" stopColor={HWA.c63} stopOpacity="0.05" />
            <stop offset="100%" stopColor={HWA.c64} stopOpacity="0" />
          </radialGradient>
          <radialGradient id={id("msMoonDisc")} cx="36%" cy="34%" r="68%">
            <stop offset="0%" stopColor={HWA.c45} />
            <stop offset="68%" stopColor={HWA.c65} />
            <stop offset="100%" stopColor={HWA.c66} />
          </radialGradient>
          <linearGradient id={id("msHarborMist")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor={HWA.c67} stopOpacity="0.54" />
            <stop offset="55%" stopColor={HWA.c68} stopOpacity="0.14" />
            <stop offset="100%" stopColor={HWA.c69} stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("msWater")} x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stopColor={HWA.c70} />
            <stop offset="55%" stopColor={HWA.c71} />
            <stop offset="100%" stopColor={HWA.c57} />
          </linearGradient>
          <linearGradient id={id("msMetal")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={HWA.c72} />
            <stop offset="26%" stopColor={HWA.c73} />
            <stop offset="48%" stopColor={HWA.c74} />
            <stop offset="74%" stopColor={HWA.c75} />
            <stop offset="100%" stopColor={HWA.c76} />
          </linearGradient>
          <linearGradient id={id("msGlass")} x1="0" y1="0" x2="1" y2="0.6">
            <stop offset="0%" stopColor={HWA.c77} stopOpacity="0.38" />
            <stop offset="32%" stopColor={HWA.c78} stopOpacity="0.12" />
            <stop offset="74%" stopColor={HWA.c79} stopOpacity="0.06" />
            <stop offset="100%" stopColor={HWA.c80} stopOpacity="0.26" />
          </linearGradient>
          <linearGradient id={id("msSand")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={HWA.c81} />
            <stop offset="40%" stopColor={HWA.c82} />
            <stop offset="78%" stopColor={HWA.c83} />
            <stop offset="100%" stopColor={HWA.c84} />
          </linearGradient>

          {/* Botanical Conservatory & Terracotta Fern + Brass Lantern */}
          <linearGradient id={id("bsSky")} x1="0.1" y1="0" x2="0.2" y2="1">
            <stop offset="0%" stopColor={HWA.c85} />
            <stop offset="46%" stopColor={HWA.c86} />
            <stop offset="82%" stopColor={HWA.c87} />
            <stop offset="100%" stopColor={HWA.c88} />
          </linearGradient>
          <linearGradient id={id("bsBeam")} x1="0.8" y1="0" x2="0.2" y2="1">
            <stop offset="0%" stopColor={HWA.c89} stopOpacity="0.22" />
            <stop offset="58%" stopColor={HWA.c90} stopOpacity="0.07" />
            <stop offset="100%" stopColor={HWA.c91} stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("bsMist")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor={HWA.c92} stopOpacity="0.78" />
            <stop offset="55%" stopColor={HWA.c93} stopOpacity="0.22" />
            <stop offset="100%" stopColor={HWA.c94} stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("bsPot")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={HWA.c95} />
            <stop offset="30%" stopColor={HWA.c96} />
            <stop offset="68%" stopColor={HWA.c97} />
            <stop offset="100%" stopColor={HWA.c98} />
          </linearGradient>
          <linearGradient id={id("bsBrass")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={HWA.c99} />
            <stop offset="38%" stopColor={HWA.c100} />
            <stop offset="76%" stopColor={HWA.c101} />
            <stop offset="100%" stopColor={HWA.c102} />
          </linearGradient>
          <radialGradient id={id("bsFly")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor={HWA.c103} stopOpacity="0.98" />
            <stop offset="42%" stopColor={HWA.c104} stopOpacity="0.44" />
            <stop offset="100%" stopColor={HWA.c105} stopOpacity="0" />
          </radialGradient>

          {/* Shared glass reflection & default incense */}
          <linearGradient id={id("glassGlint")} x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stopColor={HWA.c45} stopOpacity="0.08" />
            <stop offset="35%" stopColor={HWA.c45} stopOpacity="0.02" />
            <stop offset="100%" stopColor={HWA.c45} stopOpacity="0" />
          </linearGradient>
          <linearGradient id={id("pot")} x1="0" y1="0" x2="1" y2="0.15">
            <stop offset="0%" stopColor={HWA.c106} />
            <stop offset="28%" stopColor={HWA.c107} />
            <stop offset="52%" stopColor={HWA.c108} />
            <stop offset="76%" stopColor={HWA.c109} />
            <stop offset="100%" stopColor={HWA.c110} />
          </linearGradient>
          <linearGradient id={id("censerBrass")} x1="0" y1="0" x2="1" y2="0">
            <stop offset="0%" stopColor={HWA.c111} />
            <stop offset="30%" stopColor={HWA.c112} />
            <stop offset="58%" stopColor={HWA.c113} />
            <stop offset="100%" stopColor={HWA.c114} />
          </linearGradient>
          <radialGradient id={id("ashBed")} cx="50%" cy="45%" r="55%">
            <stop offset="0%" stopColor={HWA.c115} />
            <stop offset="58%" stopColor={HWA.c116} />
            <stop offset="100%" stopColor={HWA.c117} />
          </radialGradient>
          <linearGradient id={id("stick")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor={HWA.c118} />
            <stop offset="70%" stopColor={HWA.c119} />
            <stop offset="100%" stopColor={HWA.c120} />
          </linearGradient>
          <radialGradient id={id("ember")} cx="50%" cy="50%" r="50%">
            <stop offset="0%" stopColor={HWA.c121} stopOpacity="0.98" />
            <stop offset="30%" stopColor={HWA.c122} stopOpacity="0.54" />
            <stop offset="65%" stopColor={HWA.c123} stopOpacity="0.16" />
            <stop offset="100%" stopColor={HWA.c123} stopOpacity="0" />
          </radialGradient>
          <linearGradient id={id("smoke")} x1="0" y1="1" x2="0" y2="0">
            <stop offset="0%" stopColor={HWA.c124} stopOpacity="0.38" />
            <stop offset="52%" stopColor={HWA.c125} stopOpacity="0.16" />
            <stop offset="100%" stopColor={HWA.c125} stopOpacity="0" />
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
            <feSpecularLighting in="blur" surfaceScale="2.6" specularConstant="0.95" specularExponent="22" lightingColor={HWA.c263} result="spec">
              <fePointLight x="38" y="189" z="58" />
            </feSpecularLighting>
            <feComposite in="spec" in2="SourceAlpha" operator="in" result="specMask" />
            <feComposite in="SourceGraphic" in2="specMask" operator="arithmetic" k1="0" k2="1" k3="0.50" k4="0" />
          </filter>
          <filter id={id("stonewareBump")} x="-8%" y="-8%" width="116%" height="116%" colorInterpolationFilters="sRGB">
            <feTurbulence type="fractalNoise" baseFrequency="0.45 0.14" numOctaves="3" seed="4" result="noise" />
            <feDiffuseLighting in="noise" lightingColor={HWA.c264} surfaceScale="1.1" diffuseConstant="1.12" result="diff">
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
            <stop offset="0%" stopColor={isLight ? HWA.c331 : HWA.c332} stopOpacity="0.34" />
            <stop offset="42%" stopColor={isLight ? HWA.c333 : HWA.c334} stopOpacity="0.52" />
            <stop offset="60%" stopColor={isLight ? HWA.c335 : HWA.c336} stopOpacity="0.62" />
            <stop offset="88%" stopColor={isLight ? HWA.c337 : HWA.c338} stopOpacity="0.40" />
            <stop offset="100%" stopColor={isLight ? HWA.c339 : HWA.c340} stopOpacity="0.26" />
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
            <stop offset="0%" stopColor={HWA.c265} stopOpacity={isLight ? "0.10" : "0.18"} />
            <stop offset="60%" stopColor={HWA.c266} stopOpacity="0.04" />
            <stop offset="100%" stopColor={c9.bay1} stopOpacity="0" />
          </radialGradient>
        </defs>
  );
}

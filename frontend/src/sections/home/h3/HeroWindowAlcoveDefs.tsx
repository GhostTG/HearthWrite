import { HERO_ALCOVE_SVG_COLORS } from "../../../tokens/palettes/heroWindowAlcove";

export function HeroWindowAlcoveDefs({ id }: { id: (name: string) => string }) {
  return (
    <defs>
    {/* Default Rainy Night — 5-plane atmospheric upgrade */}
    <linearGradient id={id("sky")} x1="0.15" y1="0" x2="0.85" y2="1">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c01} />
    <stop offset="48%" stopColor={HERO_ALCOVE_SVG_COLORS.c02} />
    <stop offset="84%" stopColor={HERO_ALCOVE_SVG_COLORS.c03} />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c04} />
    </linearGradient>
    <radialGradient id={id("moonB")} cx="50%" cy="50%" r="50%">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c05} stopOpacity="0.44" />
    <stop offset="32%" stopColor={HERO_ALCOVE_SVG_COLORS.c06} stopOpacity="0.18" />
    <stop offset="68%" stopColor={HERO_ALCOVE_SVG_COLORS.c07} stopOpacity="0.06" />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c08} stopOpacity="0" />
    </radialGradient>
    <radialGradient id={id("moonD")} cx="38%" cy="35%" r="65%">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c09} />
    <stop offset="72%" stopColor={HERO_ALCOVE_SVG_COLORS.c10} />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c11} />
    </radialGradient>
    <linearGradient id={id("mist")} x1="0" y1="1" x2="0" y2="0">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c12} stopOpacity="0.56" />
    <stop offset="48%" stopColor={HERO_ALCOVE_SVG_COLORS.c13} stopOpacity="0.16" />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c14} stopOpacity="0" />
    </linearGradient>
    <radialGradient id={id("glassFrost")} cx="50%" cy="50%" r="60%">
    <stop offset="62%" stopColor={HERO_ALCOVE_SVG_COLORS.c15} stopOpacity="0" />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c16} stopOpacity="0.48" />
    </radialGradient>
    
    {/* Obsidian Eclipse & Sculpted Basalt Pillar Candle */}
    <linearGradient id={id("obSky")} x1="0.1" y1="0" x2="0.2" y2="1">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c17} />
    <stop offset="48%" stopColor={HERO_ALCOVE_SVG_COLORS.c18} />
    <stop offset="82%" stopColor={HERO_ALCOVE_SVG_COLORS.c19} />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c20} />
    </linearGradient>
    <radialGradient id={id("obCorona")} cx="50%" cy="50%" r="50%">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c21} stopOpacity="0.76" />
    <stop offset="28%" stopColor={HERO_ALCOVE_SVG_COLORS.c22} stopOpacity="0.34" />
    <stop offset="60%" stopColor={HERO_ALCOVE_SVG_COLORS.c23} stopOpacity="0.11" />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c24} stopOpacity="0" />
    </radialGradient>
    <linearGradient id={id("obMist")} x1="0" y1="1" x2="0" y2="0">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c25} stopOpacity="0.76" />
    <stop offset="52%" stopColor={HERO_ALCOVE_SVG_COLORS.c26} stopOpacity="0.34" />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c26} stopOpacity="0" />
    </linearGradient>
    <linearGradient id={id("obWax")} x1="0" y1="0" x2="1" y2="0">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c27} />
    <stop offset="26%" stopColor={HERO_ALCOVE_SVG_COLORS.c28} />
    <stop offset="54%" stopColor={HERO_ALCOVE_SVG_COLORS.c29} />
    <stop offset="82%" stopColor={HERO_ALCOVE_SVG_COLORS.c30} />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c31} />
    </linearGradient>
    <radialGradient id={id("obWaxGlow")} cx="50%" cy="0%" r="90%">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c32} stopOpacity="0.68" />
    <stop offset="44%" stopColor={HERO_ALCOVE_SVG_COLORS.c33} stopOpacity="0.26" />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c34} stopOpacity="0" />
    </radialGradient>
    <linearGradient id={id("obDish")} x1="0" y1="0" x2="1" y2="0">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c35} />
    <stop offset="34%" stopColor={HERO_ALCOVE_SVG_COLORS.c36} />
    <stop offset="68%" stopColor={HERO_ALCOVE_SVG_COLORS.c37} />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c38} />
    </linearGradient>
    <linearGradient id={id("obCopper")} x1="0" y1="0" x2="1" y2="0">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c39} />
    <stop offset="34%" stopColor={HERO_ALCOVE_SVG_COLORS.c40} />
    <stop offset="68%" stopColor={HERO_ALCOVE_SVG_COLORS.c34} />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c41} />
    </linearGradient>
    
    {/* Alabaster (True White) Sunlit Alpine Sky & Glazed Porcelain Tea Vessel */}
    <linearGradient id={id("alSky")} x1="0.1" y1="0" x2="0.2" y2="1">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c42} />
    <stop offset="48%" stopColor={HERO_ALCOVE_SVG_COLORS.c43} />
    <stop offset="86%" stopColor={HERO_ALCOVE_SVG_COLORS.c44} />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c45} />
    </linearGradient>
    <radialGradient id={id("alSun")} cx="50%" cy="50%" r="50%">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c45} stopOpacity="0.96" />
    <stop offset="38%" stopColor={HERO_ALCOVE_SVG_COLORS.c46} stopOpacity="0.48" />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c45} stopOpacity="0" />
    </radialGradient>
    <linearGradient id={id("alBeam")} x1="0.8" y1="0" x2="0.1" y2="1">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c47} stopOpacity="0.44" />
    <stop offset="60%" stopColor={HERO_ALCOVE_SVG_COLORS.c48} stopOpacity="0.14" />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c45} stopOpacity="0" />
    </linearGradient>
    <linearGradient id={id("alMist")} x1="0" y1="1" x2="0" y2="0">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c45} stopOpacity="0.72" />
    <stop offset="60%" stopColor={HERO_ALCOVE_SVG_COLORS.c49} stopOpacity="0.22" />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c45} stopOpacity="0" />
    </linearGradient>
    <linearGradient id={id("alPorc")} x1="0" y1="0" x2="1" y2="0">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c50} />
    <stop offset="28%" stopColor={HERO_ALCOVE_SVG_COLORS.c45} />
    <stop offset="64%" stopColor={HERO_ALCOVE_SVG_COLORS.c51} />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c52} />
    </linearGradient>
    <linearGradient id={id("alBrass")} x1="0" y1="0" x2="1" y2="0">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c53} />
    <stop offset="36%" stopColor={HERO_ALCOVE_SVG_COLORS.c54} />
    <stop offset="72%" stopColor={HERO_ALCOVE_SVG_COLORS.c55} />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c56} />
    </linearGradient>
    
    {/* Midnight Slate Harbor & Sculpted Brass-Steel Hourglass */}
    <linearGradient id={id("msSky")} x1="0.1" y1="0" x2="0.2" y2="1">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c57} />
    <stop offset="46%" stopColor={HERO_ALCOVE_SVG_COLORS.c58} />
    <stop offset="82%" stopColor={HERO_ALCOVE_SVG_COLORS.c59} />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c60} />
    </linearGradient>
    <radialGradient id={id("msMoonHalo")} cx="50%" cy="50%" r="50%">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c61} stopOpacity="0.46" />
    <stop offset="42%" stopColor={HERO_ALCOVE_SVG_COLORS.c62} stopOpacity="0.16" />
    <stop offset="76%" stopColor={HERO_ALCOVE_SVG_COLORS.c63} stopOpacity="0.05" />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c64} stopOpacity="0" />
    </radialGradient>
    <radialGradient id={id("msMoonDisc")} cx="36%" cy="34%" r="68%">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c45} />
    <stop offset="68%" stopColor={HERO_ALCOVE_SVG_COLORS.c65} />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c66} />
    </radialGradient>
    <linearGradient id={id("msHarborMist")} x1="0" y1="1" x2="0" y2="0">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c67} stopOpacity="0.54" />
    <stop offset="55%" stopColor={HERO_ALCOVE_SVG_COLORS.c68} stopOpacity="0.14" />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c69} stopOpacity="0" />
    </linearGradient>
    <linearGradient id={id("msWater")} x1="0" y1="0" x2="0" y2="1">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c70} />
    <stop offset="55%" stopColor={HERO_ALCOVE_SVG_COLORS.c71} />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c57} />
    </linearGradient>
    <linearGradient id={id("msMetal")} x1="0" y1="0" x2="1" y2="0">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c72} />
    <stop offset="26%" stopColor={HERO_ALCOVE_SVG_COLORS.c73} />
    <stop offset="48%" stopColor={HERO_ALCOVE_SVG_COLORS.c74} />
    <stop offset="74%" stopColor={HERO_ALCOVE_SVG_COLORS.c75} />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c76} />
    </linearGradient>
    <linearGradient id={id("msGlass")} x1="0" y1="0" x2="1" y2="0.6">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c77} stopOpacity="0.38" />
    <stop offset="32%" stopColor={HERO_ALCOVE_SVG_COLORS.c78} stopOpacity="0.12" />
    <stop offset="74%" stopColor={HERO_ALCOVE_SVG_COLORS.c79} stopOpacity="0.06" />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c80} stopOpacity="0.26" />
    </linearGradient>
    <linearGradient id={id("msSand")} x1="0" y1="0" x2="1" y2="0">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c81} />
    <stop offset="40%" stopColor={HERO_ALCOVE_SVG_COLORS.c82} />
    <stop offset="78%" stopColor={HERO_ALCOVE_SVG_COLORS.c83} />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c84} />
    </linearGradient>
    
    {/* Botanical Conservatory & Terracotta Fern + Brass Lantern */}
    <linearGradient id={id("bsSky")} x1="0.1" y1="0" x2="0.2" y2="1">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c85} />
    <stop offset="46%" stopColor={HERO_ALCOVE_SVG_COLORS.c86} />
    <stop offset="82%" stopColor={HERO_ALCOVE_SVG_COLORS.c87} />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c88} />
    </linearGradient>
    <linearGradient id={id("bsBeam")} x1="0.8" y1="0" x2="0.2" y2="1">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c89} stopOpacity="0.22" />
    <stop offset="58%" stopColor={HERO_ALCOVE_SVG_COLORS.c90} stopOpacity="0.07" />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c91} stopOpacity="0" />
    </linearGradient>
    <linearGradient id={id("bsMist")} x1="0" y1="1" x2="0" y2="0">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c92} stopOpacity="0.78" />
    <stop offset="55%" stopColor={HERO_ALCOVE_SVG_COLORS.c93} stopOpacity="0.22" />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c94} stopOpacity="0" />
    </linearGradient>
    <linearGradient id={id("bsPot")} x1="0" y1="0" x2="1" y2="0">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c95} />
    <stop offset="30%" stopColor={HERO_ALCOVE_SVG_COLORS.c96} />
    <stop offset="68%" stopColor={HERO_ALCOVE_SVG_COLORS.c97} />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c98} />
    </linearGradient>
    <linearGradient id={id("bsBrass")} x1="0" y1="0" x2="1" y2="0">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c99} />
    <stop offset="38%" stopColor={HERO_ALCOVE_SVG_COLORS.c100} />
    <stop offset="76%" stopColor={HERO_ALCOVE_SVG_COLORS.c101} />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c102} />
    </linearGradient>
    <radialGradient id={id("bsFly")} cx="50%" cy="50%" r="50%">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c103} stopOpacity="0.98" />
    <stop offset="42%" stopColor={HERO_ALCOVE_SVG_COLORS.c104} stopOpacity="0.44" />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c105} stopOpacity="0" />
    </radialGradient>
    
    {/* Shared glass reflection & default incense */}
    <linearGradient id={id("glassGlint")} x1="0" y1="0" x2="1" y2="1">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c45} stopOpacity="0.08" />
    <stop offset="35%" stopColor={HERO_ALCOVE_SVG_COLORS.c45} stopOpacity="0.02" />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c45} stopOpacity="0" />
    </linearGradient>
    <linearGradient id={id("pot")} x1="0" y1="0" x2="1" y2="0.15">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c106} />
    <stop offset="28%" stopColor={HERO_ALCOVE_SVG_COLORS.c107} />
    <stop offset="52%" stopColor={HERO_ALCOVE_SVG_COLORS.c108} />
    <stop offset="76%" stopColor={HERO_ALCOVE_SVG_COLORS.c109} />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c110} />
    </linearGradient>
    <linearGradient id={id("censerBrass")} x1="0" y1="0" x2="1" y2="0">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c111} />
    <stop offset="30%" stopColor={HERO_ALCOVE_SVG_COLORS.c112} />
    <stop offset="58%" stopColor={HERO_ALCOVE_SVG_COLORS.c113} />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c114} />
    </linearGradient>
    <radialGradient id={id("ashBed")} cx="50%" cy="45%" r="55%">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c115} />
    <stop offset="58%" stopColor={HERO_ALCOVE_SVG_COLORS.c116} />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c117} />
    </radialGradient>
    <linearGradient id={id("stick")} x1="0" y1="1" x2="0" y2="0">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c118} />
    <stop offset="70%" stopColor={HERO_ALCOVE_SVG_COLORS.c119} />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c120} />
    </linearGradient>
    <radialGradient id={id("ember")} cx="50%" cy="50%" r="50%">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c121} stopOpacity="0.98" />
    <stop offset="30%" stopColor={HERO_ALCOVE_SVG_COLORS.c122} stopOpacity="0.54" />
    <stop offset="65%" stopColor={HERO_ALCOVE_SVG_COLORS.c123} stopOpacity="0.16" />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c123} stopOpacity="0" />
    </radialGradient>
    <linearGradient id={id("smoke")} x1="0" y1="1" x2="0" y2="0">
    <stop offset="0%" stopColor={HERO_ALCOVE_SVG_COLORS.c124} stopOpacity="0.38" />
    <stop offset="52%" stopColor={HERO_ALCOVE_SVG_COLORS.c125} stopOpacity="0.16" />
    <stop offset="100%" stopColor={HERO_ALCOVE_SVG_COLORS.c125} stopOpacity="0" />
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
  );
}

export interface MetalPalette {
  goldHi: string;
  goldMid: string;
  goldLo: string;
  goldDeep: string;
  accentHi: string;
  accentMid: string;
  accentLo: string;
  accentDeep: string;
  stroke: string;
  wellCenter: string;
  wellEdge: string;
  coreHi: string;
  coreMid: string;
  coreLo: string;
  rimGlow: string;
  engrave: string;
}

export const METAL_PALETTES: Record<1 | 2 | 3 | 4, MetalPalette> = {
  // T1 Stamped Bronze — warm burnished walnut-bronze
  1: {
    goldHi: "#deb68e",
    goldMid: "#a67148",
    goldLo: "#663e22",
    goldDeep: "#361d0e",
    accentHi: "#cca078",
    accentMid: "#8f5a36",
    accentLo: "#522e16",
    accentDeep: "#291408",
    stroke: "#2e160a",
    wellCenter: "#26140d",
    wellEdge: "#110804",
    coreHi: "#f5d7b3",
    coreMid: "#c77d48",
    coreLo: "#753c18",
    rimGlow: "#c77d48",
    engrave: "#d4a67d",
  },
  // T2 Engraved Silver — warm pewter-silver (never cold blue-gray)
  2: {
    goldHi: "#f5ede4",
    goldMid: "#bfb0a2",
    goldLo: "#75675c",
    goldDeep: "#382f29",
    accentHi: "#e6d8cc",
    accentMid: "#9c8d80",
    accentLo: "#5c5047",
    accentDeep: "#2b241f",
    stroke: "#2e251f",
    wellCenter: "#261c18",
    wellEdge: "#110c0a",
    coreHi: "#fff7ed",
    coreMid: "#d4a16a",
    coreLo: "#82552b",
    rimGlow: "#e0c4a4",
    engrave: "#e0d2c3",
  },
  // T3 Forged Gold — satin heirloom antique gold
  3: {
    goldHi: "#f7e3b2",
    goldMid: "#d4a65a",
    goldLo: "#96682c",
    goldDeep: "#4a2c0e",
    accentHi: "#ebd08f",
    accentMid: "#b88435",
    accentLo: "#734a16",
    accentDeep: "#382107",
    stroke: "#331c08",
    wellCenter: "#2e1b0f",
    wellEdge: "#120904",
    coreHi: "#fff7cc",
    coreMid: "#eb9e42",
    coreLo: "#9c4d14",
    rimGlow: "#eab854",
    engrave: "#ebd08f",
  },
  // T4 Sovereign Ember — dual-metal satin Imperial Gold + Forged Ember-Copper
  4: {
    goldHi: "#f7e3b2",
    goldMid: "#d4a65a",
    goldLo: "#96682c",
    goldDeep: "#4a2c0e",
    accentHi: "#e8a77b",
    accentMid: "#b85830",
    accentLo: "#702b14",
    accentDeep: "#331006",
    stroke: "#331507",
    wellCenter: "#3b170c",
    wellEdge: "#0d0301",
    coreHi: "#ffffff",
    coreMid: "#f28330",
    coreLo: "#b8340c",
    rimGlow: "#ff9c47",
    engrave: "#e3bc78",
  },
};

export const LOCKED_PALETTE: MetalPalette = {
  goldHi: "#8c7c72",
  goldMid: "#5e514a",
  goldLo: "#3b322d",
  goldDeep: "#1f1916",
  accentHi: "#75675f",
  accentMid: "#4d423c",
  accentLo: "#2e2622",
  accentDeep: "#171210",
  stroke: "#1c1613",
  wellCenter: "#1e1714",
  wellEdge: "#0f0b09",
  coreHi: "#9e8f85",
  coreMid: "#695c54",
  coreLo: "#3b322d",
  rimGlow: "#695c54",
  engrave: "#75675f",
};

export const BADGE_COLORS = {
  starGlint: "#fff6cc",
  white: "#ffffff",
  engravingRecess: "#170602",
  bookBoardEdge: "#291008",
  bookLeafLine: "#42240a",
  engravingLine: "#522c12",
  bookBookmark: "#a62b0a",
  bookBlockEdge: "#3d2108",
  bookPageEdge: "#4a2b10",
  bookPageShadow: "#1a0903",
  bookSpine: "#361907",
  orreryBackEdge: "#1c0903",
  emblemWell: "#170703",
  hearthStone: "#4a1f0e",
  hearthGrate: "#2b1b15",
  hearthGrateEdge: "#140501",
  hearthGrateGlow: "#fff2b8",
  hearthFlame: "#fffbe6",
  instrumentWell: "#1c0904",
  hourglassSand: "#fff7cc",
  keyhole: "#171210",
  sheenGlint: "#fff9e6",
  foilGlint: "#ffe8f0",
  auraRing: "#ffd28a",
  auraGlint: "#fff4cc",
  leatherLight: "#783922",
  leatherMid: "#451c0e",
  leatherDeep: "#1c0803",
  pageLight: "#fff9ec",
  pageMid: "#f2d6a8",
  pageShade: "#ba8b54",
  pageDeep: "#5c3515",
  pageRightEdge: "#593214",
  pageRightShade: "#c4955e",
  pageRightLight: "#f7dfb8",
  pageRightMid: "#d4a772",
  pageStackLight: "#deb070",
  pageStackMid: "#966530",
  pageStackDeep: "#47280e",
  flameGlowLight: "#ffe799",
  flameGlowMid: "#ff7722",
  flameGlowEdge: "#801a00",
  rimGlowInner: "#e87d38",
  rimGlowMid: "#cfa048",
  rimGlowEdge: "#ff6a1a",
  sheen: "#fff7e6",
  foilCoral: "#ff8c69",
  foilGold: "#ffe099",
  foilRose: "#f7b2d9",
  foilBlue: "#9ee8f5",
  foilPeach: "#ffad70",
  shadow: "#080200",
  innerShadow: "#0a0301",
  crownGlint: "#fff6d6",
} as const;

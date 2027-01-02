import type { WorldSetting } from "./mapModel";
import type { AtlasBase } from "./presets";

export type AtlasPackKind = "genre" | "preset" | "feature" | "bundle";

export type AtlasPack = {
  id: string;
  name: string;
  price_embers: number;
  kind: AtlasPackKind;
  setting?: string;
  preset?: string;
  feature?: string;
  includes?: string[];
  summary: string;
};

export type AtlasEntitlements = {
  authorPremium: boolean;
  embersBalance: number;
  ownedPackIds: string[];
  unlockedSettings: string[];
  unlockedPresets: string[];
  unlockedFeatures: string[];
  packs: AtlasPack[];
  walletUrl: string;
  premiumUrl: string;
};

export const DEFAULT_ATLAS_PACKS: readonly AtlasPack[] = [
  {
    id: "atlas-scifi",
    name: "Sci-Fi & Starport Pack",
    price_embers: 500,
    kind: "genre",
    setting: "scifi",
    summary: "Sci-Fi genre tiles, starports, neon districts, and orbital facility interiors.",
  },
  {
    id: "atlas-contemporary",
    name: "Modern / Contemporary Pack",
    price_embers: 500,
    kind: "genre",
    setting: "contemporary",
    summary: "Modern city blocks, highways, mid-rises, transit hubs, and urban interiors.",
  },
  {
    id: "atlas-historical",
    name: "Historical / Victorian Pack",
    price_embers: 500,
    kind: "genre",
    setting: "historical",
    summary: "Victorian avenues, rail stations, grand manors, and period cartography.",
  },
  {
    id: "atlas-post-apoc",
    name: "Post-Apocalyptic Wasteland Pack",
    price_embers: 500,
    kind: "genre",
    setting: "post_apoc",
    summary: "Ruined overpasses, scrap settlements, bunker interiors, and wasteland terrain.",
  },
  {
    id: "atlas-dungeon",
    name: "Dungeon & Cavern Pack",
    price_embers: 500,
    kind: "preset",
    preset: "dungeon",
    summary: "Forest wilds, highland passes, ruined battlefields, subterranean caverns, and dungeon systems.",
  },
  {
    id: "atlas-print-lore",
    name: "Cartographer’s Print & Lore Pack",
    price_embers: 400,
    kind: "feature",
    feature: "print_export",
    summary: "4K high-DPI print PNG & vector SVG exports, KDP grayscale ink, and archival title cartouches.",
  },
  {
    id: "atlas-all-genres",
    name: "All-Genres Atlas Expansion Bundle",
    price_embers: 1500,
    kind: "bundle",
    includes: ["atlas-scifi", "atlas-contemporary", "atlas-historical", "atlas-post-apoc", "atlas-dungeon"],
    summary: "Unlocks all 5 genre & environment Atlas packs permanently (save 1,000 Embers).",
  },
] as const;

const SETTING_PACK_MAP: Partial<Record<WorldSetting, string>> = {
  scifi: "atlas-scifi",
  contemporary: "atlas-contemporary",
  historical: "atlas-historical",
  post_apoc: "atlas-post-apoc",
};

const LEGACY_PRESET_ID_MAP: Record<string, string> = {
  solar: "orbital",
  planetary: "planet",
};

const CORE_FREE_PRESETS = ["world", "city", "floorplan", "orbital", "planet", "image"] as const;
const ALL_UNLOCKED_PRESETS = ["world", "city", "floorplan", "dungeon", "orbital", "planet", "image"] as const;

function normalizePresetIds(raw: readonly unknown[]): string[] {
  const out: string[] = [];
  const seen = new Set<string>();
  for (const item of raw) {
    const id = String(item);
    const canonical = LEGACY_PRESET_ID_MAP[id] ?? id;
    if (!seen.has(canonical)) {
      seen.add(canonical);
      out.push(canonical);
    }
  }
  return out;
}

export function normalizeAtlasEntitlements(raw?: Partial<AtlasEntitlements> | null): AtlasEntitlements {
  if (!raw || typeof raw !== "object") {
    // Fallback when running in standalone dev/storybook without WordPress boot
    return {
      authorPremium: true,
      embersBalance: 0,
      ownedPackIds: [],
      unlockedSettings: ["fantasy", "custom", "scifi", "contemporary", "historical", "post_apoc"],
      unlockedPresets: [...ALL_UNLOCKED_PRESETS],
      unlockedFeatures: ["print_export"],
      packs: [...DEFAULT_ATLAS_PACKS],
      walletUrl: "/wallet/",
      premiumUrl: "/premium/",
    };
  }
  return {
    authorPremium: Boolean(raw.authorPremium),
    embersBalance: Number(raw.embersBalance || 0),
    ownedPackIds: Array.isArray(raw.ownedPackIds) ? raw.ownedPackIds.map(String) : [],
    unlockedSettings: Array.isArray(raw.unlockedSettings) ? raw.unlockedSettings.map(String) : ["fantasy", "custom"],
    unlockedPresets: Array.isArray(raw.unlockedPresets)
      ? normalizePresetIds(raw.unlockedPresets)
      : [...CORE_FREE_PRESETS],
    unlockedFeatures: Array.isArray(raw.unlockedFeatures) ? raw.unlockedFeatures.map(String) : [],
    packs: Array.isArray(raw.packs) && raw.packs.length > 0 ? raw.packs : [...DEFAULT_ATLAS_PACKS],
    walletUrl: String(raw.walletUrl || "/wallet/"),
    premiumUrl: String(raw.premiumUrl || "/premium/"),
  };
}

export function packIdForSetting(setting: WorldSetting): string | null {
  return SETTING_PACK_MAP[setting] ?? null;
}

export function packIdForPreset(preset: AtlasBase): string | null {
  return preset === "dungeon" ? "atlas-dungeon" : null;
}

export function isSettingUnlocked(entitlements: AtlasEntitlements, setting: WorldSetting): boolean {
  if (entitlements.authorPremium || setting === "fantasy" || setting === "custom") return true;
  return entitlements.unlockedSettings.includes(setting);
}

export function isPresetUnlocked(entitlements: AtlasEntitlements, preset: AtlasBase): boolean {
  if (entitlements.authorPremium || preset !== "dungeon") return true;
  return entitlements.unlockedPresets.includes("dungeon");
}

export function isPrintExportUnlocked(entitlements: AtlasEntitlements): boolean {
  if (entitlements.authorPremium) return true;
  return entitlements.unlockedFeatures.includes("print_export");
}

export function findAtlasPack(entitlements: AtlasEntitlements, packId: string): AtlasPack | undefined {
  return entitlements.packs.find((p) => p.id === packId) ?? DEFAULT_ATLAS_PACKS.find((p) => p.id === packId);
}

import type { MapMarkerKind, MapPoint, PinIcon, RouteLineStyle } from "../mapMarkers";
import {
  isPresetUnlocked,
  isSettingUnlocked,
  packIdForPreset,
  packIdForSetting,
  type AtlasEntitlements,
} from "./atlasPacks";
import type { LightingMood, WorldSetting } from "./mapModel";
import type { Preset } from "./presets";

export interface StarterTemplateMarker {
  name: string;
  summary: string;
  kind: MapMarkerKind;
  x: number;
  y: number;
  points?: MapPoint[];
  swatch: "accent" | "ok" | "gold" | "info";
  icon?: PinIcon;
  lineStyle?: RouteLineStyle;
  fontSize?: "sm" | "md" | "lg";
  fontStyle?: "serif" | "italic" | "caps";
  rotation?: number;
}

export interface StarterWorldTemplate {
  id: string;
  name: string;
  tagline: string;
  preset: Preset;
  fallbackPreset?: Preset;
  fallbackName?: string;
  fallbackTagline?: string;
  preferredSetting: WorldSetting;
  fallbackSetting: WorldSetting;
  style: string;
  fallbackStyle?: string;
  lighting: LightingMood;
  theme?: string;
  climate?: string;
  seaLevel?: string;
  scaleKm?: number;
  seed: string;
  markers: StarterTemplateMarker[];
  fallbackMarkers?: StarterTemplateMarker[];
}

export interface ResolvedStarterTemplateConfig {
  preset: Preset;
  setting: WorldSetting;
  style: string;
  name: string;
  tagline: string;
  markers: readonly StarterTemplateMarker[];
  /** True when the template's native preset requires a paid expansion pack. */
  requiresUnlock: boolean;
  /** Pack ID needed to unlock the template's native preset (or preferred setting if preset is free). */
  requiredPackId: string | null;
  /** True when either preset or preferred setting fell back to a free alternative. */
  isFallback: boolean;
}

export const STARTER_WORLD_TEMPLATES: readonly StarterWorldTemplate[] = [
  {
    id: "three-kingdom-fantasy",
    name: "3-Kingdom Fantasy",
    tagline: "Three rival realms, four capital pins, and a royal trade road.",
    preset: "world",
    preferredSetting: "fantasy",
    fallbackSetting: "fantasy",
    style: "continents",
    lighting: "day",
    theme: "parchment",
    climate: "temperate",
    seaLevel: "balanced",
    scaleKm: 2400,
    seed: "starter-three-kingdoms-7",
    markers: [
      {
        name: "Kingdom of Solmere",
        summary: "Sunlit coastal crownlands famed for white-stone citadels and merchant fleets.",
        kind: "region",
        x: 28,
        y: 36,
        points: [[14, 24], [38, 20], [42, 46], [24, 52], [12, 40]],
        swatch: "gold",
      },
      {
        name: "Ironwood Marches",
        summary: "Timber-walled highland provinces guarding the northern mountain passes.",
        kind: "region",
        x: 64,
        y: 30,
        points: [[50, 16], [78, 18], [82, 42], [56, 44]],
        swatch: "ok",
      },
      {
        name: "Ashen Reach",
        summary: "Volcanic southern borderlands rich in obsidian mines and ancient watchtowers.",
        kind: "region",
        x: 56,
        y: 68,
        points: [[40, 56], [72, 54], [76, 80], [44, 82]],
        swatch: "accent",
      },
      {
        name: "Sunspire Citadel",
        summary: "Capital seat of Solmere overlooking the harbor straits.",
        kind: "pin",
        x: 26,
        y: 36,
        swatch: "gold",
        icon: "keep",
      },
      {
        name: "Oakhaven Port",
        summary: "Bustling free-trade harbor linking all three realms.",
        kind: "pin",
        x: 42,
        y: 48,
        swatch: "info",
        icon: "port",
      },
      {
        name: "Frostwatch Hold",
        summary: "Mountain bastion of the Ironwood wardens.",
        kind: "pin",
        x: 66,
        y: 28,
        swatch: "ok",
        icon: "city",
      },
      {
        name: "Cinder Keep",
        summary: "Fortress carved into the black basalt ridge of Ashen Reach.",
        kind: "pin",
        x: 60,
        y: 70,
        swatch: "accent",
        icon: "hazard",
      },
      {
        name: "The King’s Highroad",
        summary: "Ancient paved caravan highway uniting the three crowns.",
        kind: "route",
        x: 48,
        y: 44,
        points: [[26, 36], [42, 48], [66, 28]],
        swatch: "accent",
        lineStyle: "dashed",
      },
      {
        name: "Whispering Sea",
        summary: "Misty inland channel dividing the western and southern coasts.",
        kind: "label",
        x: 24,
        y: 72,
        swatch: "info",
        fontSize: "md",
        fontStyle: "italic",
        rotation: -8,
      },
    ],
  },
  {
    id: "noir-city-precinct",
    name: "Noir City Precinct",
    tagline: "Rain-slicked blocks, detective HQ, docks, and getaway route.",
    preset: "city",
    preferredSetting: "contemporary",
    fallbackSetting: "custom",
    style: "planned_grid",
    lighting: "night",
    scaleKm: 4,
    seed: "starter-noir-precinct-9",
    markers: [
      {
        name: "Old Harbor District",
        summary: "Fogbound piers where smugglers unload after midnight.",
        kind: "region",
        x: 74,
        y: 66,
        points: [[58, 54], [90, 54], [90, 82], [58, 82]],
        swatch: "info",
      },
      {
        name: "Precinct 9 HQ",
        summary: "Brick-and-limestone headquarters of the homicide desk.",
        kind: "pin",
        x: 34,
        y: 34,
        swatch: "info",
        icon: "city",
      },
      {
        name: "The Velvet Lamp Club",
        summary: "Jazz speakeasy where informants trade favors over bourbon.",
        kind: "pin",
        x: 56,
        y: 42,
        swatch: "gold",
        icon: "shrine",
      },
      {
        name: "Pier 14 Warehouse",
        summary: "Abandoned cold-storage depot on the south waterfront.",
        kind: "pin",
        x: 76,
        y: 68,
        swatch: "accent",
        icon: "port",
      },
      {
        name: "Union Rail Depot",
        summary: "Midnight terminus for the express train out of town.",
        kind: "pin",
        x: 24,
        y: 66,
        swatch: "ok",
        icon: "camp",
      },
      {
        name: "Midnight Tail Route",
        summary: "Back-alley shortcut from the club to the docks.",
        kind: "route",
        x: 60,
        y: 52,
        points: [[34, 34], [56, 42], [76, 68]],
        swatch: "accent",
        lineStyle: "dashed",
      },
      {
        name: "DOWNTOWN CORE",
        summary: "Central skyline district.",
        kind: "label",
        x: 42,
        y: 20,
        swatch: "gold",
        fontSize: "sm",
        fontStyle: "caps",
      },
    ],
  },
  {
    id: "star-sector",
    name: "Star Sector",
    tagline: "Frontier jump-gate system with stations, belt, and hyperlane.",
    preset: "orbital",
    preferredSetting: "scifi",
    fallbackSetting: "custom",
    style: "frontier",
    lighting: "night",
    scaleKm: 500000,
    seed: "starter-star-sector-42",
    markers: [
      {
        name: "Helios Prime Station",
        summary: "Rotating trade habitat orbiting the inner habitable world.",
        kind: "pin",
        x: 36,
        y: 46,
        swatch: "info",
        icon: "city",
      },
      {
        name: "Drift-7 Jump Gate",
        summary: "Precursor wormhole aperture connecting to the core worlds.",
        kind: "pin",
        x: 74,
        y: 34,
        swatch: "gold",
        icon: "shrine",
      },
      {
        name: "Cinder Belt Outpost",
        summary: "Free-miner refinery tucked inside a dense ore ring.",
        kind: "pin",
        x: 62,
        y: 68,
        swatch: "accent",
        icon: "hazard",
      },
      {
        name: "Relay Beacon IX",
        summary: "Deep-space listening post at the rim of the system.",
        kind: "pin",
        x: 22,
        y: 26,
        swatch: "ok",
        icon: "peak",
      },
      {
        name: "Sovereign Hyperlane",
        summary: "Patrolled slipstream corridor from Helios Prime to Drift-7.",
        kind: "route",
        x: 55,
        y: 40,
        points: [[22, 26], [36, 46], [74, 34]],
        swatch: "info",
        lineStyle: "dotted",
      },
      {
        name: "OUTER RIM",
        summary: "Uncharted sector boundary.",
        kind: "label",
        x: 76,
        y: 78,
        swatch: "gold",
        fontSize: "md",
        fontStyle: "caps",
      },
    ],
  },
  {
    id: "academy-campus",
    name: "Academy Campus",
    tagline: "Grand estate floorplan with library, dorms, spire, and secret passage.",
    preset: "floorplan",
    preferredSetting: "fantasy",
    fallbackSetting: "fantasy",
    style: "manor",
    lighting: "day",
    scaleKm: 1,
    seed: "starter-academy-campus-12",
    markers: [
      {
        name: "Grand Archive & Library",
        summary: "Three-tiered reading hall housing restricted grimoires.",
        kind: "pin",
        x: 32,
        y: 34,
        swatch: "gold",
        icon: "shrine",
      },
      {
        name: "East Dormitory Wing",
        summary: "Student quarters overlooking the courtyard garden.",
        kind: "pin",
        x: 72,
        y: 38,
        swatch: "ok",
        icon: "city",
      },
      {
        name: "Dueling Courtyard",
        summary: "Open flagstone quad where exams and rivalries unfold.",
        kind: "pin",
        x: 50,
        y: 64,
        swatch: "accent",
        icon: "keep",
      },
      {
        name: "Headmaster’s Study",
        summary: "Locked upper sanctuary with wards along the stairs.",
        kind: "pin",
        x: 50,
        y: 24,
        swatch: "info",
        icon: "peak",
      },
      {
        name: "Night Passage",
        summary: "Hidden service hall connecting the dorms to the archives.",
        kind: "route",
        x: 52,
        y: 36,
        points: [[72, 38], [50, 44], [32, 34]],
        swatch: "accent",
        lineStyle: "dashed",
      },
      {
        name: "North Cloister",
        summary: "Covered walkway flanking the chapel wing.",
        kind: "label",
        x: 50,
        y: 82,
        swatch: "gold",
        fontSize: "sm",
        fontStyle: "serif",
      },
    ],
  },
  {
    id: "dungeon-delve",
    name: "Dungeon Delve",
    tagline: "Torchlit chambers, trap corridor, relic vault, and boss sanctum.",
    preset: "dungeon",
    fallbackPreset: "floorplan",
    fallbackName: "Sunken Keep Vault",
    fallbackTagline: "Torchlit stone halls, trap corridor, relic vault, and inner sanctum.",
    preferredSetting: "fantasy",
    fallbackSetting: "fantasy",
    style: "crystal_grotto",
    fallbackStyle: "keep",
    lighting: "night",
    scaleKm: 1,
    seed: "starter-dungeon-delve-33",
    markers: [
      {
        name: "Sunken Entrance",
        summary: "Collapsed stair descending beneath the old watchtower.",
        kind: "pin",
        x: 20,
        y: 52,
        swatch: "ok",
        icon: "camp",
      },
      {
        name: "Pendulum Corridor",
        summary: "Pressure-plate hall littered with rusted blades.",
        kind: "pin",
        x: 44,
        y: 46,
        swatch: "accent",
        icon: "hazard",
      },
      {
        name: "Relic Vault",
        summary: "Sealed side chamber holding the Wardens’ banner.",
        kind: "pin",
        x: 58,
        y: 26,
        swatch: "gold",
        icon: "ruin",
      },
      {
        name: "Obsidian Sanctum",
        summary: "Echoing cavern chamber where the guardian slumbers.",
        kind: "pin",
        x: 80,
        y: 54,
        swatch: "accent",
        icon: "keep",
      },
      {
        name: "Expedition Path",
        summary: "Chalk-marked route taken by the party.",
        kind: "route",
        x: 50,
        y: 50,
        points: [[20, 52], [44, 46], [58, 26], [80, 54]],
        swatch: "gold",
        lineStyle: "dashed",
      },
      {
        name: "THE DEEP VAULT",
        summary: "Lower level cavern inscription.",
        kind: "label",
        x: 68,
        y: 78,
        swatch: "info",
        fontSize: "md",
        fontStyle: "caps",
      },
    ],
    fallbackMarkers: [
      {
        name: "Sunken Entrance",
        summary: "Collapsed stair descending beneath the old watchtower.",
        kind: "pin",
        x: 20,
        y: 52,
        swatch: "ok",
        icon: "camp",
      },
      {
        name: "Pendulum Corridor",
        summary: "Pressure-plate hall littered with rusted blades.",
        kind: "pin",
        x: 44,
        y: 46,
        swatch: "accent",
        icon: "hazard",
      },
      {
        name: "Relic Vault",
        summary: "Sealed side chamber holding the Wardens’ banner.",
        kind: "pin",
        x: 58,
        y: 26,
        swatch: "gold",
        icon: "ruin",
      },
      {
        name: "Obsidian Sanctum",
        summary: "Fortified inner keep chamber where the guardian slumbers.",
        kind: "pin",
        x: 80,
        y: 54,
        swatch: "accent",
        icon: "keep",
      },
      {
        name: "Expedition Path",
        summary: "Chalk-marked route taken by the party.",
        kind: "route",
        x: 50,
        y: 50,
        points: [[20, 52], [44, 46], [58, 26], [80, 54]],
        swatch: "gold",
        lineStyle: "dashed",
      },
      {
        name: "THE DEEP VAULT",
        summary: "Lower keep undercroft inscription.",
        kind: "label",
        x: 68,
        y: 78,
        swatch: "info",
        fontSize: "md",
        fontStyle: "caps",
      },
    ],
  },
] as const;

export function resolveStarterTemplateConfig(
  template: StarterWorldTemplate,
  entitlements: AtlasEntitlements,
): ResolvedStarterTemplateConfig {
  const presetOk = isPresetUnlocked(entitlements, template.preset);
  const settingOk = isSettingUnlocked(entitlements, template.preferredSetting);
  const preset = presetOk ? template.preset : (template.fallbackPreset ?? "floorplan");
  const style = presetOk ? template.style : (template.fallbackStyle ?? template.style);
  const setting = settingOk ? template.preferredSetting : template.fallbackSetting;
  const name = presetOk ? template.name : (template.fallbackName ?? template.name);
  const tagline = presetOk ? template.tagline : (template.fallbackTagline ?? template.tagline);
  const markers = presetOk ? template.markers : (template.fallbackMarkers ?? template.markers);
  const presetPack = !presetOk ? packIdForPreset(template.preset) : null;
  const settingPack = !settingOk ? packIdForSetting(template.preferredSetting) : null;
  return {
    preset,
    setting,
    style,
    name,
    tagline,
    markers,
    requiresUnlock: !presetOk,
    requiredPackId: presetPack ?? settingPack,
    isFallback: !presetOk || !settingOk,
  };
}
